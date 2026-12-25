<?php

namespace App\Services\Admin;

use App\Models\Restaurant;
use App\Support\CurrentRestaurant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class SalesReportService
{
    public function generate(string $fromDate, string $toDate): array
    {
        $restaurantId = (int) app(CurrentRestaurant::class)->id();
        $restaurant = Restaurant::query()->findOrFail($restaurantId);

        $timezone = $restaurant->timezone ?: config('app.timezone', 'UTC');
        $fromLocal = CarbonImmutable::createFromFormat('!Y-m-d', $fromDate, $timezone)->startOfDay();
        $toLocal = CarbonImmutable::createFromFormat('!Y-m-d', $toDate, $timezone)->startOfDay();

        $startUtc = $fromLocal->utc()->toDateTimeString();
        $endExclusiveUtc = $toLocal->addDay()->startOfDay()->utc()->toDateTimeString();

        $summary = $this->getSummary($restaurantId, $startUtc, $endExclusiveUtc);

        return [
            'summary' => $summary,
            'by_day' => $this->getByDay($restaurantId, $fromLocal, $toLocal),
            'by_payment_method' => $this->getByPaymentMethod($restaurantId, $startUtc, $endExclusiveUtc),
            'top_menus' => $this->getTopMenus($restaurantId, $startUtc, $endExclusiveUtc),
        ];
    }

    private function getSummary(int $restaurantId, string $startUtc, string $endExclusiveUtc): array
    {
        $summary = DB::table('orders')
            ->where('restaurant_id', $restaurantId)
            ->where('payment_status', 'paid')
            ->where('created_at', '>=', $startUtc)
            ->where('created_at', '<', $endExclusiveUtc)
            ->selectRaw('COUNT(*) as orders_count, COALESCE(SUM(total), 0) as total_sales, COALESCE(AVG(total), 0) as average_order_value')
            ->first();

        return [
            'orders_count' => (int) $summary->orders_count,
            'total_sales' => round((float) $summary->total_sales, 2),
            'average_order_value' => round((float) $summary->average_order_value, 2),
        ];
    }

    private function getByDay(int $restaurantId, CarbonImmutable $fromLocal, CarbonImmutable $toLocal): array
    {
        $calendarRows = [];
        $bindings = [];

        $day = $fromLocal->startOfDay();

        while ($day->lessThanOrEqualTo($toLocal)) {
            $nextDay = $day->addDay()->startOfDay();

            $calendarRows[] = 'SELECT ? AS report_date, ? AS start_at, ? AS end_at';
            $bindings[] = $day->toDateString();
            $bindings[] = $day->utc()->toDateTimeString();
            $bindings[] = $nextDay->utc()->toDateTimeString();

            $day = $nextDay;
        }

        $calendarSql = implode(' UNION ALL ', $calendarRows);

        $sql = "SELECT calendar.report_date,
                       COUNT(orders.id) AS orders_count,
                       COALESCE(SUM(orders.total), 0) AS total
                FROM ({$calendarSql}) AS calendar
                LEFT JOIN orders
                    ON orders.restaurant_id = ?
                    AND orders.payment_status = ?
                    AND orders.created_at >= calendar.start_at
                    AND orders.created_at < calendar.end_at
                GROUP BY calendar.report_date
                ORDER BY calendar.report_date";

        $bindings[] = $restaurantId;
        $bindings[] = 'paid';

        $rows = DB::select($sql, $bindings);

        return array_map(fn ($row) => [
            'date' => $row->report_date,
            'orders_count' => (int) $row->orders_count,
            'total' => round((float) $row->total, 2),
        ], $rows);
    }

    private function getByPaymentMethod(int $restaurantId, string $startUtc, string $endExclusiveUtc): array
    {
        $rows = DB::table('orders')
            ->where('restaurant_id', $restaurantId)
            ->where('payment_status', 'paid')
            ->where('created_at', '>=', $startUtc)
            ->where('created_at', '<', $endExclusiveUtc)
            ->groupBy('payment_method')
            ->orderBy('payment_method')
            ->selectRaw('payment_method, COUNT(*) as orders_count, COALESCE(SUM(total), 0) as total')
            ->get();

        return $rows->map(fn ($row) => [
            'payment_method' => $row->payment_method,
            'orders_count' => (int) $row->orders_count,
            'total' => round((float) $row->total, 2),
        ])->all();
    }

    private function getTopMenus(int $restaurantId, string $startUtc, string $endExclusiveUtc): array
    {
        $rows = DB::table('order_items as oi')
            ->join('orders as o', 'o.id', '=', 'oi.order_id')
            ->leftJoin('menus as m', 'm.id', '=', 'oi.menu_id')
            ->where('o.restaurant_id', $restaurantId)
            ->where('o.payment_status', 'paid')
            ->where('o.created_at', '>=', $startUtc)
            ->where('o.created_at', '<', $endExclusiveUtc)
            ->groupBy('oi.menu_id')
            ->selectRaw("oi.menu_id, COALESCE(MAX(oi.menu_name), MAX(m.name), 'Unknown menu') as name, SUM(oi.quantity) as quantity, COALESCE(SUM(oi.subtotal), 0) as revenue")
            ->orderByDesc('quantity')
            ->orderByDesc('revenue')
            ->orderBy('oi.menu_id')
            ->limit(10)
            ->get();

        return $rows->map(fn ($row) => [
            'menu_id' => (int) $row->menu_id,
            'name' => $row->name,
            'quantity' => (int) $row->quantity,
            'revenue' => round((float) $row->revenue, 2),
        ])->all();
    }
}

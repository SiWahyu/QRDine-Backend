<?php

namespace App\Services;

use App\Models\Restaurant;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class SubscriptionService
{
    public function updateForRestaurant(Restaurant $restaurant, array $data): Subscription
    {
        return DB::transaction(function () use ($restaurant, $data) {
            $subscription = Subscription::query()
                ->where('restaurant_id', $restaurant->id)
                ->lockForUpdate()
                ->first();

            if ($subscription === null) {
                $subscription = new Subscription;
                $subscription->restaurant_id = $restaurant->id;
                $subscription->plan_id = $data['plan_id'];
                $subscription->status = $data['status'] ?? 'active';
                $subscription->fill($this->subscriptionAttributes($data));
            } else {
                $subscription->fill(array_merge(
                    Arr::only($data, ['plan_id', 'status', 'notes']),
                    $this->subscriptionAttributes($data)
                ));
            }

            $subscription->save();

            return $subscription->fresh(['plan']);
        });
    }

    /**
     * @return array{0: Subscription, 1: SubscriptionPayment}
     */
    public function recordPayment(Restaurant $restaurant, array $data, ?int $recordedBy): array
    {
        return DB::transaction(function () use ($restaurant, $data, $recordedBy) {
            $subscription = Subscription::query()
                ->where('restaurant_id', $restaurant->id)
                ->lockForUpdate()
                ->first();

            if ($subscription === null) {
                abort(404, 'Langganan restoran tidak ditemukan.');
            }

            $now = CarbonImmutable::now();
            $periodEnd = $subscription->periodEnd();
            $base = $periodEnd !== null && $periodEnd->greaterThan($now)
                ? $periodEnd
                : $now;
            $newPeriodEnd = $base->addMonthsNoOverflow((int) $data['months']);

            $subscription->status = 'active';
            $subscription->current_period_end = $newPeriodEnd;
            $subscription->save();

            $payment = $subscription->payments()->create([
                'amount' => (int) $data['amount'],
                'months' => (int) $data['months'],
                'paid_at' => ! empty($data['paid_at'])
                    ? $this->toAppTimezone($data['paid_at'])
                    : $now,
                'method' => $data['method'],
                'reference' => $data['reference'] ?? null,
                'notes' => $data['notes'] ?? null,
                'recorded_by' => $recordedBy,
            ]);

            return [$subscription->fresh(['plan']), $payment->load('recordedBy')];
        });
    }

    private function subscriptionAttributes(array $data): array
    {
        $attributes = Arr::only($data, ['trial_ends_at', 'current_period_end', 'notes']);

        foreach (['trial_ends_at', 'current_period_end'] as $field) {
            if (array_key_exists($field, $attributes)) {
                $attributes[$field] = $attributes[$field] === null
                    ? null
                    : $this->toAppTimezone($attributes[$field]);
            }
        }

        return $attributes;
    }

    private function toAppTimezone(mixed $value): CarbonImmutable
    {
        return CarbonImmutable::parse($value)
            ->setTimezone(config('app.timezone', 'UTC'));
    }
}

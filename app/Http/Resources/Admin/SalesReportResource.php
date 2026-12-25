<?php

namespace App\Http\Resources\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SalesReportResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'summary' => $this->resource['summary'],
            'by_day' => $this->resource['by_day'],
            'by_payment_method' => $this->resource['by_payment_method'],
            'top_menus' => $this->resource['top_menus'],
        ];
    }
}

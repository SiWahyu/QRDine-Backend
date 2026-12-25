<?php

namespace App\Http\Requests\Report;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class SalesReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->has('from') || $validator->errors()->has('to')) {
                return;
            }

            $fromInput = (string) $this->input('from');
            $toInput = (string) $this->input('to');

            $from = CarbonImmutable::createFromFormat('!Y-m-d', $fromInput, 'UTC');
            $to = CarbonImmutable::createFromFormat('!Y-m-d', $toInput, 'UTC');

            if ($from === false || $from->format('Y-m-d') !== $fromInput) {
                $validator->errors()->add('from', 'The from field must be a valid date.');
            }

            if ($to === false || $to->format('Y-m-d') !== $toInput) {
                $validator->errors()->add('to', 'The to field must be a valid date.');
            }

            if ($validator->errors()->has('from') || $validator->errors()->has('to')) {
                return;
            }

            if ($to->lessThan($from)) {
                $validator->errors()->add('to', 'The to date must be after or equal to the from date.');

                return;
            }

            if ((int) $from->diffInDays($to) + 1 > 366) {
                $validator->errors()->add('to', 'The date range may not exceed 366 days.');
            }
        });
    }
}

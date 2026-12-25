<?php

namespace App\Http\Requests\Subscription;

use App\Models\Restaurant;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSubscriptionRequest extends FormRequest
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
        $restaurant = $this->route('restaurant');
        $hasSubscription = $restaurant instanceof Restaurant
            && $restaurant->subscription()->exists();

        $planRules = $hasSubscription
            ? ['sometimes', 'required', 'integer', Rule::exists('plans', 'id')]
            : ['required', 'integer', Rule::exists('plans', 'id')];

        $trialEndRules = $this->input('status') === 'trial'
            ? ['required', 'date']
            : ['sometimes', 'nullable', 'date'];

        return [
            'plan_id' => $planRules,
            'status' => ['sometimes', 'required', 'string', Rule::in(['active', 'trial', 'canceled'])],
            'trial_ends_at' => $trialEndRules,
            'current_period_end' => ['sometimes', 'nullable', 'date'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }
}

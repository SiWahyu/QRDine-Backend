<?php

namespace App\Http\Requests\Table;

use App\Support\CurrentRestaurant;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTableRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'number' => [
                'required',
                'string',
                'max:20',
                Rule::unique('tables', 'number')
                    ->where(fn ($query) => $query->where('restaurant_id', app(CurrentRestaurant::class)->id()))
                    ->ignore($this->table->id),
            ],
        ];
    }
}

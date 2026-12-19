<?php

namespace App\Http\Requests\Menu;

use App\Support\CurrentRestaurant;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateMenuRequest extends FormRequest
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
            'category_id' => [
                'required',
                'integer',
                Rule::exists('categories', 'id')
                    ->where('restaurant_id', app(CurrentRestaurant::class)->id())
                    ->whereNull('deleted_at'),
            ],

            'name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('menus', 'name')
                    ->where(fn ($query) => $query->where('restaurant_id', app(CurrentRestaurant::class)->id()))
                    ->ignore($this->menu->id),
            ],

            'description' => [
                'nullable',
                'string',
            ],

            'price' => [
                'required',
                'integer',
                'min:0',
            ],

            'image' => [
                'nullable',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:2048',
            ],

            'is_available' => [
                'required',
                'boolean',
            ],
        ];
    }
}

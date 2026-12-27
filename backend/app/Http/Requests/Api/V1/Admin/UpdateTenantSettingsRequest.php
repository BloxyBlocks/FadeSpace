<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Admin;

use DateTimeZone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateTenantSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'timezone' => ['sometimes', 'string', Rule::in(DateTimeZone::listIdentifiers())],
            'currency' => ['sometimes', 'string', 'regex:/^[A-Z]{3}$/'],
            'locale' => ['sometimes', 'string', 'regex:/^[a-z]{2}(?:_[A-Z]{2})?$/'],
            'slot_grid_minutes' => ['sometimes', 'integer', Rule::in([5, 10, 15, 20, 30])],
            'min_advance_minutes' => ['sometimes', 'integer', 'min:0', 'max:10080'],
            'max_advance_days' => ['sometimes', 'integer', 'min:1', 'max:365'],
            'cancel_window_minutes' => ['sometimes', 'integer', 'min:0', 'max:10080'],
            'grace_minutes' => ['sometimes', 'integer', 'min:0', 'max:240'],
            'payment_methods' => ['sometimes', 'array', 'min:1'],
            'payment_methods.*' => ['string', Rule::in(['cash', 'nequi', 'daviplata', 'card', 'transfer'])],
            'business_hours' => ['sometimes', 'array', 'size:7'],
            'business_hours.*.weekday' => ['required', 'integer', 'between:0,6', 'distinct'],
            'business_hours.*.is_open' => ['required', 'boolean'],
            'business_hours.*.opens_at' => ['required', 'date_format:H:i'],
            'business_hours.*.closes_at' => ['required', 'date_format:H:i'],
            'brand' => ['sometimes', 'array'],
            'brand.primary_color' => ['sometimes', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'brand.secondary_color' => ['sometimes', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'brand.accent_color' => ['sometimes', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
        ];
    }
}

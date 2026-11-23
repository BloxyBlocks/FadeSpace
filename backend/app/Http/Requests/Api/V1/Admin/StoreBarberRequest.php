<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Admin;

use App\Domain\Identity\CommissionType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreBarberRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:150'],
            'password' => ['required', 'string', 'min:12', 'max:255'],
            'commission_type' => ['required', Rule::enum(CommissionType::class)],
            'commission_rate' => ['required', 'numeric', 'min:0', 'max:999999'],
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Realtime;

use Illuminate\Foundation\Http\FormRequest;

final class AvailabilitySnapshotRequest extends FormRequest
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
            'barber_id' => ['required', 'integer'],
            'service_ids' => ['required', 'array', 'min:1'],
            'service_ids.*' => ['required', 'integer', 'distinct'],
            'date' => ['required', 'date_format:Y-m-d'],
        ];
    }
}

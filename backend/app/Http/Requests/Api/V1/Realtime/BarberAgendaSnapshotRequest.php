<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Realtime;

use Illuminate\Foundation\Http\FormRequest;

final class BarberAgendaSnapshotRequest extends FormRequest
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
            'date' => ['nullable', 'date_format:Y-m-d'],
        ];
    }
}

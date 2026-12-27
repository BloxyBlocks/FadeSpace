<?php

declare(strict_types=1);

namespace App\Domain\Catalog;

/**
 * Motivos de bloqueo de tiempo de una silla (RF-07, RN-21).
 */
enum TimeBlockReason: string
{
    case QuickBlock = 'quick_block';
    case Lunch = 'lunch';
    case Personal = 'personal';
    case Vacation = 'vacation';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::QuickBlock => 'Bloqueo rápido',
            self::Lunch => 'Almuerzo',
            self::Personal => 'Asunto personal',
            self::Vacation => 'Vacaciones',
            self::Other => 'Otro',
        };
    }
}

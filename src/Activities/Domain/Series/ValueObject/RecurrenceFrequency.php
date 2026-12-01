<?php

declare(strict_types=1);

namespace App\Activities\Domain\Series\ValueObject;

/**
 * Frequência base de uma série de atividades.
 */
enum RecurrenceFrequency: string
{
    case DAILY = 'daily';
    case WEEKLY = 'weekly';
}

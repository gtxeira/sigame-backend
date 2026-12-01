<?php

declare(strict_types=1);

namespace App\Activities\Domain\Series\ValueObject;

/**
 * Estado de uma série de atividades.
 */
enum SeriesStatus: string
{
    case ACTIVE = 'active';
    case PAUSED = 'paused';
    case ENDED = 'ended';
}

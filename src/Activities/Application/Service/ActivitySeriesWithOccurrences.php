<?php

declare(strict_types=1);

namespace App\Activities\Application\Service;

use App\Activities\Domain\Activity\Entity\Activity;
use App\Activities\Domain\Series\Entity\ActivitySeries;

/**
 * Resultado de uma operação de série com as ocorrências recém-materializadas.
 */
final readonly class ActivitySeriesWithOccurrences
{
    /**
     * @param list<Activity> $occurrences
     */
    public function __construct(
        public ActivitySeries $series,
        public array $occurrences,
    ) {
    }
}

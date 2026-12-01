<?php

declare(strict_types=1);

namespace App\Activities\Application\UseCase\UpdateActivitySeries;

use App\Activities\Application\Service\ActivitySeriesRecurrenceInput;
use App\Activities\Domain\Activity\ValueObject\ActivityGroupId;
use App\Activities\Domain\Activity\ValueObject\ActivityUserId;
use App\Activities\Domain\Series\ValueObject\ActivitySeriesId;

/**
 * Atualiza o template e/ou a regra de uma série.
 *
 * `effectiveFrom` ativa o modo "esta e as próximas": a série atual é encerrada
 * na véspera e uma nova série é criada a partir da data informada.
 */
final readonly class UpdateActivitySeriesCommand
{
    public function __construct(
        public ActivityGroupId $groupId,
        public ActivitySeriesId $seriesId,
        public ActivityUserId $actorId,
        public bool $isAdminSigame,
        public bool $titleProvided,
        public string $title,
        public bool $descriptionProvided,
        public ?string $description,
        public bool $meetingPointProvided,
        public string $meetingPoint,
        public bool $routeProvided,
        public string $route,
        public bool $distanceProvided,
        public int $estimatedDistanceMeters,
        public bool $durationProvided,
        public ?int $estimatedDurationMinutes,
        public ?ActivitySeriesRecurrenceInput $recurrence,
        public bool $effectiveFromProvided,
        public string $effectiveFrom,
    ) {
    }
}

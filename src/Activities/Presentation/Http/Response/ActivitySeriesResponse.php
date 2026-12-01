<?php

declare(strict_types=1);

namespace App\Activities\Presentation\Http\Response;

use App\Activities\Domain\Activity\Entity\Activity;
use App\Activities\Domain\Activity\ValueObject\ActivityUserId;
use App\Activities\Domain\Series\Entity\ActivitySeries;
use OpenApi\Attributes as OA;

#[OA\Schema(description: 'Dados de uma série de atividades recorrentes.')]
final readonly class ActivitySeriesResponse
{
    /**
     * @param list<ActivitySummaryResponse> $nextOccurrences
     */
    public function __construct(
        #[OA\Property(format: 'uuid')]
        public string $id,
        #[OA\Property(format: 'uuid')]
        public string $groupId,
        #[OA\Property(format: 'uuid')]
        public string $createdBy,
        #[OA\Property(example: 'Corrida no Parque')]
        public string $title,
        #[OA\Property(nullable: true)]
        public ?string $description,
        #[OA\Property(example: 'Portão principal do parque')]
        public string $meetingPoint,
        #[OA\Property(example: 'Volta completa na pista externa')]
        public string $route,
        #[OA\Property(example: 5000)]
        public int $estimatedDistanceMeters,
        #[OA\Property(nullable: true, example: 60)]
        public ?int $estimatedDurationMinutes,
        #[OA\Property(ref: ActivitySeriesRecurrenceResponse::class)]
        public ActivitySeriesRecurrenceResponse $recurrence,
        #[OA\Property(example: 'active')]
        public string $status,
        #[OA\Property(format: 'date-time', nullable: true)]
        public ?string $pausedAt,
        #[OA\Property(format: 'date-time', nullable: true)]
        public ?string $endedAt,
        #[OA\Property(nullable: true)]
        public ?string $endReason,
        #[OA\Property(type: 'array', items: new OA\Items(ref: ActivitySummaryResponse::class))]
        public array $nextOccurrences,
        #[OA\Property(example: true)]
        public bool $canManage,
        #[OA\Property(format: 'date-time')]
        public string $createdAt,
        #[OA\Property(format: 'date-time')]
        public string $updatedAt,
    ) {
    }

    /**
     * @param list<Activity> $nextOccurrences
     */
    public static function fromEntity(
        ActivitySeries $series,
        array $nextOccurrences,
        ?ActivityUserId $viewer,
        bool $canManage,
    ): self {
        return new self(
            id: $series->id()->value(),
            groupId: $series->groupId()->value(),
            createdBy: $series->createdBy()->value(),
            title: $series->title()->value(),
            description: $series->description()?->value(),
            meetingPoint: $series->meetingPoint()->value(),
            route: $series->route()->value(),
            estimatedDistanceMeters: $series->estimatedDistanceMeters(),
            estimatedDurationMinutes: $series->estimatedDurationMinutes(),
            recurrence: ActivitySeriesRecurrenceResponse::fromRule($series->rule()),
            status: $series->status()->value,
            pausedAt: $series->pausedAt()?->toIsoStringWithMilliseconds(),
            endedAt: $series->endedAt()?->toIsoStringWithMilliseconds(),
            endReason: $series->endReason(),
            nextOccurrences: array_map(
                static fn (Activity $activity): ActivitySummaryResponse => ActivitySummaryResponse::fromEntity(
                    $activity,
                    $viewer,
                    $canManage,
                ),
                $nextOccurrences,
            ),
            canManage: $canManage,
            createdAt: $series->createdAt()->toIsoStringWithMilliseconds(),
            updatedAt: $series->updatedAt()->toIsoStringWithMilliseconds(),
        );
    }
}

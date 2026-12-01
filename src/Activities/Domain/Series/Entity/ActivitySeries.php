<?php

declare(strict_types=1);

namespace App\Activities\Domain\Series\Entity;

use App\Activities\Domain\Activity\ValueObject\ActivityDescription;
use App\Activities\Domain\Activity\ValueObject\ActivityGroupId;
use App\Activities\Domain\Activity\ValueObject\ActivityRoute;
use App\Activities\Domain\Activity\ValueObject\ActivityTitle;
use App\Activities\Domain\Activity\ValueObject\ActivityUserId;
use App\Activities\Domain\Activity\ValueObject\EstimatedDistance;
use App\Activities\Domain\Activity\ValueObject\MeetingPoint;
use App\Activities\Domain\Series\ValueObject\ActivitySeriesId;
use App\Activities\Domain\Series\ValueObject\RecurrenceFrequency;
use App\Activities\Domain\Series\ValueObject\RecurrenceRule;
use App\Activities\Domain\Series\ValueObject\SeriesStatus;
use App\Shared\Domain\ValueObject\Instant;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

/**
 * Modelo de uma série de atividades recorrentes.
 *
 * A série guarda apenas o template e a regra. As ocorrências são atividades
 * comuns materializadas pelo scheduler, preservando o ciclo de vida e a
 * presença já existentes no agregado Activity.
 */
#[ORM\Entity]
#[ORM\Table(name: 'activity_series')]
#[ORM\Index(name: 'idx_activity_series_group_status', columns: ['group_id', 'status'])]
#[ORM\Index(name: 'idx_activity_series_status_created', columns: ['status', 'created_at'])]
final class ActivitySeries
{
    private function __construct(
        #[ORM\Id]
        #[ORM\Column(type: 'activity_series_id', unique: true)]
        private ActivitySeriesId $id,

        #[ORM\Column(type: 'activity_group_id')]
        private readonly ActivityGroupId $groupId,

        #[ORM\Column(type: 'activity_user_id')]
        private readonly ActivityUserId $createdBy,

        #[ORM\Column(type: 'activity_title', length: 100)]
        private ActivityTitle $title,

        #[ORM\Column(type: 'activity_description', length: 500, nullable: true)]
        private ?ActivityDescription $description,

        #[ORM\Column(type: 'meeting_point', length: 255)]
        private MeetingPoint $meetingPoint,

        #[ORM\Column(type: 'activity_route', length: 500)]
        private ActivityRoute $route,

        #[ORM\Column(type: 'integer')]
        private int $estimatedDistanceMeters,

        #[ORM\Column(type: 'integer', nullable: true)]
        private ?int $estimatedDurationMinutes,

        #[ORM\Column(type: 'string', length: 20, enumType: RecurrenceFrequency::class)]
        private RecurrenceFrequency $frequency,

        #[ORM\Column(type: 'smallint')]
        private int $interval,

        /** @var list<int> */
        #[ORM\Column(type: 'json')]
        private array $byWeekday,

        #[ORM\Column(type: 'date_immutable')]
        private DateTimeImmutable $startsOn,

        #[ORM\Column(type: 'string', length: 5)]
        private string $startTime,

        #[ORM\Column(type: 'string', length: 64)]
        private string $timezone,

        #[ORM\Column(type: 'date_immutable', nullable: true)]
        private ?DateTimeImmutable $endsOn,

        #[ORM\Column(type: 'smallint', nullable: true)]
        private ?int $maxOccurrences,

        #[ORM\Column(type: 'string', length: 20, enumType: SeriesStatus::class)]
        private SeriesStatus $status,

        #[ORM\Column(type: 'instant', nullable: true)]
        private ?Instant $pausedAt,

        #[ORM\Column(type: 'instant', nullable: true)]
        private ?Instant $endedAt,

        #[ORM\Column(type: 'activity_user_id', nullable: true)]
        private ?ActivityUserId $endedBy,

        #[ORM\Column(type: 'string', length: 500, nullable: true)]
        private ?string $endReason,

        #[ORM\Column(type: 'instant')]
        private readonly Instant $createdAt,

        #[ORM\Column(type: 'instant')]
        private Instant $updatedAt,
    ) {
    }

    public static function create(
        ActivityGroupId $groupId,
        ActivityUserId $createdBy,
        ActivityTitle $title,
        ?ActivityDescription $description,
        MeetingPoint $meetingPoint,
        ActivityRoute $route,
        EstimatedDistance $estimatedDistance,
        ?int $estimatedDurationMinutes,
        RecurrenceRule $rule,
    ): self {
        $now = Instant::now();

        return new self(
            id: ActivitySeriesId::generate(),
            groupId: $groupId,
            createdBy: $createdBy,
            title: $title,
            description: $description,
            meetingPoint: $meetingPoint,
            route: $route,
            estimatedDistanceMeters: $estimatedDistance->meters(),
            estimatedDurationMinutes: $estimatedDurationMinutes,
            frequency: $rule->frequency(),
            interval: $rule->interval(),
            byWeekday: $rule->weekdays(),
            startsOn: $rule->startsOn(),
            startTime: $rule->startTime(),
            timezone: $rule->timezone(),
            endsOn: $rule->endsOn(),
            maxOccurrences: $rule->maxOccurrences(),
            status: SeriesStatus::ACTIVE,
            pausedAt: null,
            endedAt: null,
            endedBy: null,
            endReason: null,
            createdAt: $now,
            updatedAt: $now,
        );
    }

    public function updateTemplate(
        ActivityTitle $title,
        ?ActivityDescription $description,
        MeetingPoint $meetingPoint,
        ActivityRoute $route,
        EstimatedDistance $estimatedDistance,
        ?int $estimatedDurationMinutes,
    ): void {
        $this->title = $title;
        $this->description = $description;
        $this->meetingPoint = $meetingPoint;
        $this->route = $route;
        $this->estimatedDistanceMeters = $estimatedDistance->meters();
        $this->estimatedDurationMinutes = $estimatedDurationMinutes;
        $this->touch();
    }

    public function updateRule(RecurrenceRule $rule): void
    {
        $this->frequency = $rule->frequency();
        $this->interval = $rule->interval();
        $this->byWeekday = $rule->weekdays();
        $this->startsOn = $rule->startsOn();
        $this->startTime = $rule->startTime();
        $this->timezone = $rule->timezone();
        $this->endsOn = $rule->endsOn();
        $this->maxOccurrences = $rule->maxOccurrences();
        $this->touch();
    }

    public function pause(Instant $now): bool
    {
        if (SeriesStatus::ACTIVE !== $this->status) {
            return false;
        }

        $this->status = SeriesStatus::PAUSED;
        $this->pausedAt = $now;
        $this->touch();

        return true;
    }

    public function resume(Instant $now): bool
    {
        if (SeriesStatus::PAUSED !== $this->status) {
            return false;
        }

        $this->status = SeriesStatus::ACTIVE;
        $this->pausedAt = null;
        $this->touch();

        return true;
    }

    public function end(Instant $now, ?ActivityUserId $actor, ?string $reason): bool
    {
        if (SeriesStatus::ENDED === $this->status) {
            return false;
        }

        $this->status = SeriesStatus::ENDED;
        $this->endedAt = $now;
        $this->endedBy = $actor;
        $this->endReason = $reason;
        $this->touch();

        return true;
    }

    /**
     * Encerra a série na véspera da data informada, preservando o histórico.
     */
    public function endBefore(DateTimeImmutable $date, Instant $now): void
    {
        if (SeriesStatus::ENDED === $this->status) {
            return;
        }

        $this->endsOn = $date->modify('-1 day');
        $this->status = SeriesStatus::ENDED;
        $this->endedAt = $now;
        $this->endedBy = null;
        $this->endReason = 'Série substituída por uma nova configuração.';
        $this->touch();
    }

    public function rule(): RecurrenceRule
    {
        return RecurrenceRule::restore(
            frequency: $this->frequency,
            interval: $this->interval,
            weekdays: $this->byWeekday,
            startsOn: $this->startsOn,
            startTime: $this->startTime,
            timezone: $this->timezone,
            endsOn: $this->endsOn,
            maxOccurrences: $this->maxOccurrences,
        );
    }

    public function id(): ActivitySeriesId
    {
        return $this->id;
    }

    public function groupId(): ActivityGroupId
    {
        return $this->groupId;
    }

    public function createdBy(): ActivityUserId
    {
        return $this->createdBy;
    }

    public function title(): ActivityTitle
    {
        return $this->title;
    }

    public function description(): ?ActivityDescription
    {
        return $this->description;
    }

    public function meetingPoint(): MeetingPoint
    {
        return $this->meetingPoint;
    }

    public function route(): ActivityRoute
    {
        return $this->route;
    }

    public function estimatedDistanceMeters(): int
    {
        return $this->estimatedDistanceMeters;
    }

    public function estimatedDurationMinutes(): ?int
    {
        return $this->estimatedDurationMinutes;
    }

    public function maxOccurrences(): ?int
    {
        return $this->maxOccurrences;
    }

    public function status(): SeriesStatus
    {
        return $this->status;
    }

    public function pausedAt(): ?Instant
    {
        return $this->pausedAt;
    }

    public function endedAt(): ?Instant
    {
        return $this->endedAt;
    }

    public function endedBy(): ?ActivityUserId
    {
        return $this->endedBy;
    }

    public function endReason(): ?string
    {
        return $this->endReason;
    }

    public function createdAt(): Instant
    {
        return $this->createdAt;
    }

    public function updatedAt(): Instant
    {
        return $this->updatedAt;
    }

    public function isActive(): bool
    {
        return SeriesStatus::ACTIVE === $this->status;
    }

    public function isPaused(): bool
    {
        return SeriesStatus::PAUSED === $this->status;
    }

    public function isEnded(): bool
    {
        return SeriesStatus::ENDED === $this->status;
    }

    private function touch(): void
    {
        $this->updatedAt = Instant::now();
    }
}

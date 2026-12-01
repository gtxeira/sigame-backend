<?php

declare(strict_types=1);

namespace App\Activities\Domain\Series\Event;

use App\Shared\Domain\Event\AbstractDomainEvent;
use App\Shared\Domain\ValueObject\Instant;

/**
 * Evento disparado quando o template ou a regra de uma série é alterado.
 */
final readonly class ActivitySeriesUpdated extends AbstractDomainEvent
{
    private function __construct(
        private string $seriesId,
        private string $groupId,
        private string $actorId,
        private string $title,
        private string $schedule,
        private bool $split,
        Instant $occurredAt,
    ) {
        parent::__construct($occurredAt);
    }

    public static function now(
        string $seriesId,
        string $groupId,
        string $actorId,
        string $title,
        string $schedule,
        bool $split = false,
    ): self {
        return new self($seriesId, $groupId, $actorId, $title, $schedule, $split, Instant::now());
    }

    public function eventName(): string
    {
        return 'activity.series.updated';
    }

    public function userId(): string
    {
        return $this->actorId;
    }

    public function seriesId(): string
    {
        return $this->seriesId;
    }

    public function groupId(): string
    {
        return $this->groupId;
    }

    public function actorId(): string
    {
        return $this->actorId;
    }

    public function title(): string
    {
        return $this->title;
    }

    public function schedule(): string
    {
        return $this->schedule;
    }

    public function split(): bool
    {
        return $this->split;
    }
}

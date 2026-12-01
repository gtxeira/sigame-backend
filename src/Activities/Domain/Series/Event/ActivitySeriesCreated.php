<?php

declare(strict_types=1);

namespace App\Activities\Domain\Series\Event;

use App\Shared\Domain\Event\AbstractDomainEvent;
use App\Shared\Domain\ValueObject\Instant;

/**
 * Evento disparado quando uma série de atividades é criada.
 */
final readonly class ActivitySeriesCreated extends AbstractDomainEvent
{
    private function __construct(
        private string $seriesId,
        private string $groupId,
        private string $createdBy,
        private string $title,
        private string $schedule,
        Instant $occurredAt,
    ) {
        parent::__construct($occurredAt);
    }

    public static function now(
        string $seriesId,
        string $groupId,
        string $createdBy,
        string $title,
        string $schedule,
    ): self {
        return new self($seriesId, $groupId, $createdBy, $title, $schedule, Instant::now());
    }

    public function eventName(): string
    {
        return 'activity.series.created';
    }

    public function userId(): string
    {
        return $this->createdBy;
    }

    public function seriesId(): string
    {
        return $this->seriesId;
    }

    public function groupId(): string
    {
        return $this->groupId;
    }

    public function createdBy(): string
    {
        return $this->createdBy;
    }

    public function title(): string
    {
        return $this->title;
    }

    public function schedule(): string
    {
        return $this->schedule;
    }
}

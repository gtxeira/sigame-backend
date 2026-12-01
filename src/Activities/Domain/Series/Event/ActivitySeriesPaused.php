<?php

declare(strict_types=1);

namespace App\Activities\Domain\Series\Event;

use App\Shared\Domain\Event\AbstractDomainEvent;
use App\Shared\Domain\ValueObject\Instant;

/**
 * Evento disparado quando uma série é pausada.
 */
final readonly class ActivitySeriesPaused extends AbstractDomainEvent
{
    private function __construct(
        private string $seriesId,
        private string $groupId,
        private string $actorId,
        private string $title,
        Instant $occurredAt,
    ) {
        parent::__construct($occurredAt);
    }

    public static function now(
        string $seriesId,
        string $groupId,
        string $actorId,
        string $title,
    ): self {
        return new self($seriesId, $groupId, $actorId, $title, Instant::now());
    }

    public function eventName(): string
    {
        return 'activity.series.paused';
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
}

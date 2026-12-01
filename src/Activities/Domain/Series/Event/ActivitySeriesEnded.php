<?php

declare(strict_types=1);

namespace App\Activities\Domain\Series\Event;

use App\Shared\Domain\Event\AbstractDomainEvent;
use App\Shared\Domain\ValueObject\Instant;

/**
 * Evento disparado quando uma série é encerrada.
 */
final readonly class ActivitySeriesEnded extends AbstractDomainEvent
{
    private function __construct(
        private string $seriesId,
        private string $groupId,
        private ?string $actorId,
        private string $title,
        private ?string $reason,
        Instant $occurredAt,
    ) {
        parent::__construct($occurredAt);
    }

    public static function now(
        string $seriesId,
        string $groupId,
        ?string $actorId,
        string $title,
        ?string $reason,
    ): self {
        return new self($seriesId, $groupId, $actorId, $title, $reason, Instant::now());
    }

    public function eventName(): string
    {
        return 'activity.series.ended';
    }

    public function userId(): ?string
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

    public function actorId(): ?string
    {
        return $this->actorId;
    }

    public function title(): string
    {
        return $this->title;
    }

    public function reason(): ?string
    {
        return $this->reason;
    }
}

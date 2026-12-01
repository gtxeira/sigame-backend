<?php

declare(strict_types=1);

namespace App\Activities\Application\Service;

use App\Activities\Domain\Activity\Repository\ActivityRepositoryInterface;
use App\Activities\Domain\Activity\ValueObject\ActivityReason;
use App\Activities\Domain\Activity\ValueObject\ActivityUserId;
use App\Activities\Domain\Series\Entity\ActivitySeries;
use App\Shared\Domain\ValueObject\Instant;

/**
 * Cancela as ocorrências futuras de uma série sem disparar um evento por
 * atividade: a notificação é única, no nível da série.
 */
final readonly class ActivitySeriesCanceller
{
    public function __construct(
        private ActivityRepositoryInterface $activityRepository,
    ) {
    }

    public function cancelFuture(
        ActivitySeries $series,
        Instant $from,
        ?ActivityUserId $actorId,
        Instant $now,
        string $reason,
        bool $releaseSlot = false,
    ): int {
        $activityReason = ActivityReason::fromString($reason)->value();
        $cancelled = 0;

        foreach ($this->activityRepository->findScheduledBySeries($series->id(), $from) as $activity) {
            $cancel = $activity->cancel(
                actor: $actorId,
                reason: $activityReason,
                now: $now,
                automatic: true,
            );

            if ($cancel->isFailure() || false === $cancel->value()) {
                continue;
            }

            if ($releaseSlot) {
                $activity->releaseSeriesSlot();
            }

            $this->activityRepository->save($activity);
            ++$cancelled;
        }

        return $cancelled;
    }
}

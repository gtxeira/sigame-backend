<?php

declare(strict_types=1);

namespace App\Activities\Application\UseCase\CancelActivitySeries;

use App\Activities\Application\Service\ActivityAccessPolicy;
use App\Activities\Application\Service\ActivitySeriesCanceller;
use App\Activities\Domain\Activity\ValueObject\ActivityReason;
use App\Activities\Domain\Error\ActivityErrors;
use App\Activities\Domain\Series\Entity\ActivitySeries;
use App\Activities\Domain\Series\Event\ActivitySeriesEnded;
use App\Activities\Domain\Series\Repository\ActivitySeriesRepositoryInterface;
use App\Shared\Application\Event\EventDispatcherInterface;
use App\Shared\Application\Group\GroupAccessReaderInterface;
use App\Shared\Domain\Functional\Result;
use App\Shared\Domain\ValueObject\Instant;

/**
 * Encerra uma série e cancela as ocorrências futuras ainda agendadas.
 */
final readonly class CancelActivitySeriesHandler
{
    private const string DEFAULT_REASON = 'Série de atividades encerrada.';

    public function __construct(
        private ActivitySeriesRepositoryInterface $activitySeriesRepository,
        private ActivitySeriesCanceller $canceller,
        private GroupAccessReaderInterface $groupAccessReader,
        private ActivityAccessPolicy $accessPolicy,
        private EventDispatcherInterface $eventDispatcher,
    ) {
    }

    /**
     * @return Result<ActivitySeries>
     */
    public function __invoke(CancelActivitySeriesCommand $command): Result
    {
        return $this->activitySeriesRepository->transactional(function () use ($command): Result {
            $series = $this->activitySeriesRepository->findByIdForUpdate($command->seriesId);

            if (null === $series || !$series->groupId()->equals($command->groupId)) {
                return Result::failure([ActivityErrors::seriesNotFound()]);
            }

            $group = $this->groupAccessReader->snapshot(
                $series->groupId()->value(),
                $command->actorId->value(),
            );
            $accessError = $this->accessPolicy->canManage($group, $command->isAdminSigame);

            if (null !== $accessError) {
                return Result::failure([$accessError]);
            }

            $reason = null;

            if (null !== $command->reason && '' !== trim($command->reason)) {
                $reasonResult = ActivityReason::fromString($command->reason);

                if ($reasonResult->isInvalid()) {
                    return Result::failure($reasonResult->errors());
                }

                $reason = $reasonResult->value()->value();
            }

            $now = Instant::now();

            if ($series->end($now, $command->actorId, $reason)) {
                $this->activitySeriesRepository->save($series);
                $this->canceller->cancelFuture(
                    $series,
                    $now,
                    $command->actorId,
                    $now,
                    $reason ?? self::DEFAULT_REASON,
                );

                $this->eventDispatcher->dispatch(ActivitySeriesEnded::now(
                    seriesId: $series->id()->value(),
                    groupId: $series->groupId()->value(),
                    actorId: $command->actorId->value(),
                    title: $series->title()->value(),
                    reason: $reason,
                ));
            }

            return Result::success($series);
        });
    }
}

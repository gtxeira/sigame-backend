<?php

declare(strict_types=1);

namespace App\Activities\Application\UseCase\PauseActivitySeries;

use App\Activities\Application\Service\ActivityAccessPolicy;
use App\Activities\Domain\Error\ActivityErrors;
use App\Activities\Domain\Series\Entity\ActivitySeries;
use App\Activities\Domain\Series\Event\ActivitySeriesPaused;
use App\Activities\Domain\Series\Repository\ActivitySeriesRepositoryInterface;
use App\Shared\Application\Event\EventDispatcherInterface;
use App\Shared\Application\Group\GroupAccessReaderInterface;
use App\Shared\Domain\Functional\Result;
use App\Shared\Domain\ValueObject\Instant;

/**
 * Pausa a geração de uma série, mantendo as ocorrências já criadas.
 */
final readonly class PauseActivitySeriesHandler
{
    public function __construct(
        private ActivitySeriesRepositoryInterface $activitySeriesRepository,
        private GroupAccessReaderInterface $groupAccessReader,
        private ActivityAccessPolicy $accessPolicy,
        private EventDispatcherInterface $eventDispatcher,
    ) {
    }

    /**
     * @return Result<ActivitySeries>
     */
    public function __invoke(PauseActivitySeriesCommand $command): Result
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

            if ($series->isEnded()) {
                return Result::failure([ActivityErrors::seriesNotActive()]);
            }

            if ($series->pause(Instant::now())) {
                $this->activitySeriesRepository->save($series);
                $this->eventDispatcher->dispatch(ActivitySeriesPaused::now(
                    seriesId: $series->id()->value(),
                    groupId: $series->groupId()->value(),
                    actorId: $command->actorId->value(),
                    title: $series->title()->value(),
                ));
            }

            return Result::success($series);
        });
    }
}

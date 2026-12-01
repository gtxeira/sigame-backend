<?php

declare(strict_types=1);

namespace App\Activities\Application\UseCase\ResumeActivitySeries;

use App\Activities\Application\Service\ActivityAccessPolicy;
use App\Activities\Application\Service\ActivitySeriesMaterializer;
use App\Activities\Application\Service\ActivitySeriesWithOccurrences;
use App\Activities\Domain\Error\ActivityErrors;
use App\Activities\Domain\Series\Event\ActivitySeriesResumed;
use App\Activities\Domain\Series\Repository\ActivitySeriesRepositoryInterface;
use App\Shared\Application\Event\EventDispatcherInterface;
use App\Shared\Application\Group\GroupAccessReaderInterface;
use App\Shared\Domain\Functional\Result;
use App\Shared\Domain\ValueObject\Instant;

/**
 * Retoma uma série pausada e repõe as ocorrências do horizonte.
 */
final readonly class ResumeActivitySeriesHandler
{
    public function __construct(
        private ActivitySeriesRepositoryInterface $activitySeriesRepository,
        private ActivitySeriesMaterializer $materializer,
        private GroupAccessReaderInterface $groupAccessReader,
        private ActivityAccessPolicy $accessPolicy,
        private EventDispatcherInterface $eventDispatcher,
    ) {
    }

    /**
     * @return Result<ActivitySeriesWithOccurrences>
     */
    public function __invoke(ResumeActivitySeriesCommand $command): Result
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

            $now = Instant::now();
            $occurrences = [];

            if ($series->resume($now)) {
                $this->activitySeriesRepository->save($series);
                $occurrences = $this->materializer->materialize($series, $now);

                $this->eventDispatcher->dispatch(ActivitySeriesResumed::now(
                    seriesId: $series->id()->value(),
                    groupId: $series->groupId()->value(),
                    actorId: $command->actorId->value(),
                    title: $series->title()->value(),
                    schedule: $series->rule()->describe(),
                ));
            }

            return Result::success(new ActivitySeriesWithOccurrences($series, $occurrences));
        });
    }
}

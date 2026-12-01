<?php

declare(strict_types=1);

namespace App\Activities\Application\UseCase\GetActivitySeries;

use App\Activities\Application\Service\ActivityAccessPolicy;
use App\Activities\Application\Service\ActivitySeriesWithOccurrences;
use App\Activities\Domain\Activity\Repository\ActivityRepositoryInterface;
use App\Activities\Domain\Error\ActivityErrors;
use App\Activities\Domain\Series\Repository\ActivitySeriesRepositoryInterface;
use App\Shared\Application\Group\GroupAccessReaderInterface;
use App\Shared\Domain\Functional\Result;
use App\Shared\Domain\ValueObject\Instant;

/**
 * Detalha uma série com as próximas ocorrências materializadas.
 */
final readonly class GetActivitySeriesHandler
{
    private const int UPCOMING_LIMIT = 10;

    public function __construct(
        private ActivitySeriesRepositoryInterface $activitySeriesRepository,
        private ActivityRepositoryInterface $activityRepository,
        private GroupAccessReaderInterface $groupAccessReader,
        private ActivityAccessPolicy $accessPolicy,
    ) {
    }

    /**
     * @return Result<ActivitySeriesWithOccurrences>
     */
    public function __invoke(GetActivitySeriesQuery $query): Result
    {
        $series = $this->activitySeriesRepository->findById($query->seriesId);

        if (null === $series || !$series->groupId()->equals($query->groupId)) {
            return Result::failure([ActivityErrors::seriesNotFound()]);
        }

        $group = $this->groupAccessReader->snapshot(
            $series->groupId()->value(),
            $query->viewerId->value(),
        );
        $accessError = $this->accessPolicy->canView($group, $query->isAdminSigame);

        if (null !== $accessError) {
            return Result::failure([$accessError]);
        }

        return Result::success(new ActivitySeriesWithOccurrences(
            $series,
            $this->activityRepository->findScheduledBySeries(
                $series->id(),
                Instant::now(),
                self::UPCOMING_LIMIT,
            ),
        ));
    }
}

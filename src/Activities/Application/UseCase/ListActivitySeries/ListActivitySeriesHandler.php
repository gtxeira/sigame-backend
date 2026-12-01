<?php

declare(strict_types=1);

namespace App\Activities\Application\UseCase\ListActivitySeries;

use App\Activities\Application\Service\ActivityAccessPolicy;
use App\Activities\Application\Service\ActivitySeriesWithOccurrences;
use App\Activities\Domain\Activity\Repository\ActivityRepositoryInterface;
use App\Activities\Domain\Series\Repository\ActivitySeriesRepositoryInterface;
use App\Shared\Application\Group\GroupAccessReaderInterface;
use App\Shared\Domain\Functional\Result;
use App\Shared\Domain\ValueObject\Instant;

/**
 * Lista as séries do grupo com as próximas ocorrências materializadas.
 */
final readonly class ListActivitySeriesHandler
{
    private const int UPCOMING_LIMIT = 5;

    public function __construct(
        private ActivitySeriesRepositoryInterface $activitySeriesRepository,
        private ActivityRepositoryInterface $activityRepository,
        private GroupAccessReaderInterface $groupAccessReader,
        private ActivityAccessPolicy $accessPolicy,
    ) {
    }

    /**
     * @return Result<list<ActivitySeriesWithOccurrences>>
     */
    public function __invoke(ListActivitySeriesQuery $query): Result
    {
        $group = $this->groupAccessReader->snapshot(
            $query->groupId->value(),
            $query->viewerId->value(),
        );
        $accessError = $this->accessPolicy->canView($group, $query->isAdminSigame);

        if (null !== $accessError) {
            return Result::failure([$accessError]);
        }

        $now = Instant::now();
        $series = [];

        foreach ($this->activitySeriesRepository->findByGroup($query->groupId) as $item) {
            $series[] = new ActivitySeriesWithOccurrences(
                $item,
                $this->activityRepository->findScheduledBySeries(
                    $item->id(),
                    $now,
                    self::UPCOMING_LIMIT,
                ),
            );
        }

        return Result::success($series);
    }
}

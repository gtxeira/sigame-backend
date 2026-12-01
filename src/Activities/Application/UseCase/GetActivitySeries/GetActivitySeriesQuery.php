<?php

declare(strict_types=1);

namespace App\Activities\Application\UseCase\GetActivitySeries;

use App\Activities\Domain\Activity\ValueObject\ActivityGroupId;
use App\Activities\Domain\Activity\ValueObject\ActivityUserId;
use App\Activities\Domain\Series\ValueObject\ActivitySeriesId;

final readonly class GetActivitySeriesQuery
{
    public function __construct(
        public ActivityGroupId $groupId,
        public ActivitySeriesId $seriesId,
        public ActivityUserId $viewerId,
        public bool $isAdminSigame,
    ) {
    }
}

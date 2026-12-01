<?php

declare(strict_types=1);

namespace App\Activities\Application\UseCase\ListActivitySeries;

use App\Activities\Domain\Activity\ValueObject\ActivityGroupId;
use App\Activities\Domain\Activity\ValueObject\ActivityUserId;

final readonly class ListActivitySeriesQuery
{
    public function __construct(
        public ActivityGroupId $groupId,
        public ActivityUserId $viewerId,
        public bool $isAdminSigame,
    ) {
    }
}

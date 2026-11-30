<?php

declare(strict_types=1);

use App\Activities\Application\UseCase\CloseExpiredActivities\CloseExpiredActivitiesHandler;
use App\Gamification\Application\UseCase\ApplyInactivityDecay\ApplyInactivityDecayHandler;
use App\Groups\Application\UseCase\ArchiveIdleFormingGroups\ArchiveIdleFormingGroupsHandler;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

it('registers the scheduled maintenance handlers in messenger', function (string $handler): void {
    $attributes = (new ReflectionClass($handler))->getAttributes(AsMessageHandler::class);

    expect($attributes)->not->toBeEmpty();
})->with([
    'activities' => [CloseExpiredActivitiesHandler::class],
    'groups' => [ArchiveIdleFormingGroupsHandler::class],
    'gamification' => [ApplyInactivityDecayHandler::class],
]);

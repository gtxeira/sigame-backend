<?php

declare(strict_types=1);

use App\Activities\Application\Service\ActivitySeriesMaterializer;
use App\Activities\Application\UseCase\GenerateActivitySeries\GenerateActivitySeriesHandler;
use App\Activities\Application\UseCase\GenerateActivitySeries\GenerateActivitySeriesMessage;
use App\Activities\Domain\Activity\Repository\ActivityRepositoryInterface;
use App\Activities\Domain\Activity\ValueObject\ActivityGroupId;
use App\Activities\Domain\Activity\ValueObject\ActivityRoute;
use App\Activities\Domain\Activity\ValueObject\ActivityTitle;
use App\Activities\Domain\Activity\ValueObject\ActivityUserId;
use App\Activities\Domain\Activity\ValueObject\EstimatedDistance;
use App\Activities\Domain\Activity\ValueObject\MeetingPoint;
use App\Activities\Domain\Series\Entity\ActivitySeries;
use App\Activities\Domain\Series\Repository\ActivitySeriesRepositoryInterface;
use App\Activities\Domain\Series\ValueObject\RecurrenceFrequency;
use App\Activities\Domain\Series\ValueObject\RecurrenceRule;
use App\Groups\Domain\Group\Entity\Group;
use App\Groups\Domain\Group\Repository\GroupRepositoryInterface;
use App\Groups\Domain\Group\ValueObject\GroupName;
use App\Groups\Domain\Group\ValueObject\MemberUserId;
use App\Shared\Domain\ValueObject\Instant;
use App\Shared\Domain\ValueObject\Modality;
use Tests\IntegrationTestCase;

/**
 * @return array{group: Group, adminId: MemberUserId}
 */
function seriesIntegrationGroup(IntegrationTestCase $test, string $name, int $approvedMembers): array
{
    $adminId = MemberUserId::generate();
    $group = Group::create(
        name: GroupName::fromString($name)->value(),
        description: null,
        modality: Modality::RUNNING,
        communicationLink: null,
        createdBy: $adminId,
    );

    for ($index = 1; $index < $approvedMembers; ++$index) {
        $membership = $group->requestMembership(MemberUserId::generate())->value();
        $group->approveMembership($membership->id(), $adminId, 0)->value();
    }

    $test->service(GroupRepositoryInterface::class)->save($group);

    return ['group' => $group, 'adminId' => $adminId];
}

function seriesIntegrationSeries(Group $group, MemberUserId $adminId): ActivitySeries
{
    $startsOn = new DateTimeImmutable('+1 day', new DateTimeZone('America/Sao_Paulo'));
    $rule = RecurrenceRule::create(
        frequency: RecurrenceFrequency::WEEKLY,
        interval: 1,
        weekdays: [(int) $startsOn->format('N')],
        startsOn: $startsOn->format('Y-m-d'),
        startTime: '19:00',
        endsOn: null,
        maxOccurrences: null,
        timezone: 'America/Sao_Paulo',
    )->value();

    return ActivitySeries::create(
        groupId: ActivityGroupId::fromString($group->id()->value()),
        createdBy: ActivityUserId::fromString($adminId->value()),
        title: ActivityTitle::fromString('Corrida recorrente')->value(),
        description: null,
        meetingPoint: MeetingPoint::fromString('Portão principal')->value(),
        route: ActivityRoute::fromString('Volta completa')->value(),
        estimatedDistance: EstimatedDistance::fromMeters(5000)->value(),
        estimatedDurationMinutes: 60,
        rule: $rule,
    );
}

it('materializes each series date only once', function () {
    $context = seriesIntegrationGroup($this, 'Grupo recorrente', 3);
    $series = seriesIntegrationSeries($context['group'], $context['adminId']);

    $seriesRepository = $this->service(ActivitySeriesRepositoryInterface::class);
    $activityRepository = $this->service(ActivityRepositoryInterface::class);
    $materializer = $this->service(ActivitySeriesMaterializer::class);
    $handler = $this->service(GenerateActivitySeriesHandler::class);

    $seriesRepository->save($series);
    $materializer->materialize($series, Instant::now());

    $materialized = $activityRepository->countBySeries($series->id());

    $handler(new GenerateActivitySeriesMessage());
    $handler(new GenerateActivitySeriesMessage());

    expect($materialized)->toBeGreaterThan(0)
        ->and($activityRepository->countBySeries($series->id()))->toBe($materialized);
});

it('does not materialize series of forming groups', function () {
    $context = seriesIntegrationGroup($this, 'Grupo em formação', 1);
    $series = seriesIntegrationSeries($context['group'], $context['adminId']);

    $this->service(ActivitySeriesRepositoryInterface::class)->save($series);

    $this->service(GenerateActivitySeriesHandler::class)(new GenerateActivitySeriesMessage());

    expect($this->service(ActivityRepositoryInterface::class)->countBySeries($series->id()))->toBe(0);
});

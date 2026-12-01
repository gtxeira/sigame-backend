<?php

declare(strict_types=1);

namespace App\Activities\Application\UseCase\CreateActivitySeries;

use App\Activities\Application\Service\ActivityAccessPolicy;
use App\Activities\Application\Service\ActivitySeriesMaterializer;
use App\Activities\Application\Service\ActivitySeriesWithOccurrences;
use App\Activities\Domain\Activity\ValueObject\ActivityDescription;
use App\Activities\Domain\Activity\ValueObject\ActivityRoute;
use App\Activities\Domain\Activity\ValueObject\ActivityTitle;
use App\Activities\Domain\Activity\ValueObject\EstimatedDistance;
use App\Activities\Domain\Activity\ValueObject\EstimatedDuration;
use App\Activities\Domain\Activity\ValueObject\MeetingPoint;
use App\Activities\Domain\Error\ActivityErrors;
use App\Activities\Domain\Series\Entity\ActivitySeries;
use App\Activities\Domain\Series\Event\ActivitySeriesCreated;
use App\Activities\Domain\Series\Repository\ActivitySeriesRepositoryInterface;
use App\Activities\Domain\Series\ValueObject\RecurrenceRule;
use App\Shared\Application\Event\EventDispatcherInterface;
use App\Shared\Application\Group\GroupAccessReaderInterface;
use App\Shared\Domain\Functional\Result;
use App\Shared\Domain\Functional\ValidationResult;
use App\Shared\Domain\ValueObject\Instant;
use DateTimeZone;
use Throwable;

/**
 * Cria uma série de atividades e materializa as ocorrências iniciais.
 */
final readonly class CreateActivitySeriesHandler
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
    public function __invoke(CreateActivitySeriesCommand $command): Result
    {
        $validation = ValidationResult::combine(
            ActivityTitle::fromString($command->title),
            null === $command->description || '' === trim($command->description)
                ? ValidationResult::valid(null)
                : ActivityDescription::fromString($command->description),
            Instant::fromString($command->startsAt, 'startsAt'),
            EstimatedDuration::fromMinutes($command->estimatedDurationMinutes),
            MeetingPoint::fromString($command->meetingPoint),
            ActivityRoute::fromString($command->route),
            EstimatedDistance::fromMeters($command->estimatedDistanceMeters),
        );

        if ($validation->isInvalid()) {
            return Result::failure($validation->errors());
        }

        [
            $title,
            $description,
            $startsAt,
            $estimatedDuration,
            $meetingPoint,
            $route,
            $estimatedDistance,
        ] = $validation->value();

        $timezoneName = $command->recurrence->timezone ?? RecurrenceRule::DEFAULT_TIMEZONE;

        try {
            $timezone = new DateTimeZone($timezoneName);
        } catch (Throwable) {
            $timezone = new DateTimeZone(RecurrenceRule::DEFAULT_TIMEZONE);
        }

        $localAnchor = $startsAt->inTimezone($timezone);

        [$rule, $ruleErrors] = $command->recurrence->buildRule(
            startsOn: $localAnchor->format('Y-m-d'),
            defaultStartTime: $localAnchor->format('H:i'),
        );

        if (null === $rule || [] !== $ruleErrors) {
            return Result::failure($ruleErrors);
        }

        if (!$rule->firstOccurrence()->isAfter(Instant::now())) {
            return Result::failure([ActivityErrors::startInPast()]);
        }

        $group = $this->groupAccessReader->snapshot(
            $command->groupId->value(),
            $command->actorId->value(),
        );

        foreach ([
            $this->accessPolicy->canManage($group, $command->isAdminSigame),
            $this->accessPolicy->groupAcceptsActivities($group),
        ] as $error) {
            if (null !== $error) {
                return Result::failure([$error]);
            }
        }

        $series = ActivitySeries::create(
            groupId: $command->groupId,
            createdBy: $command->actorId,
            title: $title,
            description: $description,
            meetingPoint: $meetingPoint,
            route: $route,
            estimatedDistance: $estimatedDistance,
            estimatedDurationMinutes: $estimatedDuration?->minutes(),
            rule: $rule,
        );

        $occurrences = $this->activitySeriesRepository->transactional(
            function () use ($series): array {
                $this->activitySeriesRepository->save($series);

                return $this->materializer->materialize($series, Instant::now());
            },
        );

        $this->eventDispatcher->dispatch(ActivitySeriesCreated::now(
            seriesId: $series->id()->value(),
            groupId: $series->groupId()->value(),
            createdBy: $series->createdBy()->value(),
            title: $series->title()->value(),
            schedule: $series->rule()->describe(),
        ));

        return Result::success(new ActivitySeriesWithOccurrences($series, $occurrences));
    }
}

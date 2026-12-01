<?php

declare(strict_types=1);

namespace App\Activities\Application\UseCase\UpdateActivitySeries;

use App\Activities\Application\Service\ActivityAccessPolicy;
use App\Activities\Application\Service\ActivitySeriesCanceller;
use App\Activities\Application\Service\ActivitySeriesMaterializer;
use App\Activities\Application\Service\ActivitySeriesWithOccurrences;
use App\Activities\Domain\Activity\Repository\ActivityRepositoryInterface;
use App\Activities\Domain\Activity\ValueObject\ActivityDescription;
use App\Activities\Domain\Activity\ValueObject\ActivityRoute;
use App\Activities\Domain\Activity\ValueObject\ActivityTitle;
use App\Activities\Domain\Activity\ValueObject\EstimatedDistance;
use App\Activities\Domain\Activity\ValueObject\EstimatedDuration;
use App\Activities\Domain\Activity\ValueObject\MeetingPoint;
use App\Activities\Domain\Error\ActivityErrors;
use App\Activities\Domain\Series\Entity\ActivitySeries;
use App\Activities\Domain\Series\Event\ActivitySeriesUpdated;
use App\Activities\Domain\Series\Repository\ActivitySeriesRepositoryInterface;
use App\Activities\Domain\Series\ValueObject\RecurrenceRule;
use App\Shared\Application\Event\EventDispatcherInterface;
use App\Shared\Application\Group\GroupAccessReaderInterface;
use App\Shared\Domain\Error\ValidationErrors;
use App\Shared\Domain\Functional\Result;
use App\Shared\Domain\Functional\ValidationResult;
use App\Shared\Domain\ValueObject\Instant;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Atualiza uma série e materializa as novas ocorrências quando a regra muda.
 */
final readonly class UpdateActivitySeriesHandler
{
    private const string UPDATE_REASON = 'Série de atividades atualizada.';

    public function __construct(
        private ActivitySeriesRepositoryInterface $activitySeriesRepository,
        private ActivityRepositoryInterface $activityRepository,
        private ActivitySeriesMaterializer $materializer,
        private ActivitySeriesCanceller $canceller,
        private GroupAccessReaderInterface $groupAccessReader,
        private ActivityAccessPolicy $accessPolicy,
        private EventDispatcherInterface $eventDispatcher,
    ) {
    }

    /**
     * @return Result<ActivitySeriesWithOccurrences>
     */
    public function __invoke(UpdateActivitySeriesCommand $command): Result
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

            $templateChanged = $command->titleProvided
                || $command->descriptionProvided
                || $command->meetingPointProvided
                || $command->routeProvided
                || $command->distanceProvided
                || $command->durationProvided;

            if (!$templateChanged && null === $command->recurrence && !$command->effectiveFromProvided) {
                return Result::failure([
                    ValidationErrors::fieldRequired('body', 'Informe ao menos um campo para atualização.'),
                ]);
            }

            $validation = ValidationResult::combine(
                $command->titleProvided
                    ? ActivityTitle::fromString($command->title)
                    : ValidationResult::valid($series->title()),
                match (true) {
                    !$command->descriptionProvided => ValidationResult::valid($series->description()),
                    null === $command->description || '' === trim($command->description) => ValidationResult::valid(null),
                    default => ActivityDescription::fromString($command->description),
                },
                $command->meetingPointProvided
                    ? MeetingPoint::fromString($command->meetingPoint)
                    : ValidationResult::valid($series->meetingPoint()),
                $command->routeProvided
                    ? ActivityRoute::fromString($command->route)
                    : ValidationResult::valid($series->route()),
                $command->distanceProvided
                    ? EstimatedDistance::fromMeters($command->estimatedDistanceMeters)
                    : ValidationResult::valid(EstimatedDistance::fromMeters($series->estimatedDistanceMeters())->value()),
                $command->durationProvided
                    ? EstimatedDuration::fromMinutes($command->estimatedDurationMinutes)
                    : ValidationResult::valid(EstimatedDuration::fromMinutes($series->estimatedDurationMinutes())->value()),
            );

            $errors = [];
            $effectiveFrom = null;

            if ($command->effectiveFromProvided) {
                $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $command->effectiveFrom, new DateTimeZone('UTC'));
                $parseErrors = DateTimeImmutable::getLastErrors();

                if (false === $parsed || (false !== $parseErrors && (0 < $parseErrors['warning_count'] || 0 < $parseErrors['error_count']))) {
                    $errors[] = ValidationErrors::invalidFormat(
                        'effectiveFrom',
                        'Informe a data no formato AAAA-MM-DD.',
                    );
                } else {
                    $effectiveFrom = $parsed;
                }
            }

            if ($validation->isInvalid() || [] !== $errors) {
                return Result::failure([...$validation->errors(), ...$errors]);
            }

            [
                $title,
                $description,
                $meetingPoint,
                $route,
                $estimatedDistance,
                $estimatedDuration,
            ] = $validation->value();

            $currentRule = $series->rule();
            $split = null !== $effectiveFrom
                && $effectiveFrom->format('Y-m-d') > $currentRule->startsOn()->format('Y-m-d');

            if ($split && !$currentRule->isOccurrenceDate($effectiveFrom)) {
                return Result::failure([
                    ValidationErrors::invalidChoice(
                        'effectiveFrom',
                        'A data informada não corresponde a uma ocorrência desta série.',
                    ),
                ]);
            }

            $rule = $currentRule;

            if (null !== $command->recurrence) {
                $startsOn = $split
                    ? $effectiveFrom->format('Y-m-d')
                    : $currentRule->startsOn()->format('Y-m-d');

                [$rule, $ruleErrors] = $command->recurrence->buildRule($startsOn, $currentRule->startTime());

                if (null === $rule || [] !== $ruleErrors) {
                    return Result::failure($ruleErrors);
                }
            } elseif ($split) {
                $rule = RecurrenceRule::restore(
                    frequency: $currentRule->frequency(),
                    interval: $currentRule->interval(),
                    weekdays: $currentRule->weekdays(),
                    startsOn: $effectiveFrom,
                    startTime: $currentRule->startTime(),
                    timezone: $currentRule->timezone(),
                    endsOn: $currentRule->endsOn(),
                    maxOccurrences: $currentRule->maxOccurrences(),
                );
            }

            $now = Instant::now();
            $durationChanged = $command->durationProvided
                && $series->estimatedDurationMinutes() !== $estimatedDuration?->minutes();

            if ($split) {
                $series->endBefore($effectiveFrom, $now);
                $this->activitySeriesRepository->save($series);
                $this->canceller->cancelFuture(
                    $series,
                    self::localMidnight($effectiveFrom, $currentRule->timezone()),
                    $command->actorId,
                    $now,
                    self::UPDATE_REASON,
                );

                $newSeries = ActivitySeries::create(
                    groupId: $series->groupId(),
                    createdBy: $command->actorId,
                    title: $title,
                    description: $description,
                    meetingPoint: $meetingPoint,
                    route: $route,
                    estimatedDistance: $estimatedDistance,
                    estimatedDurationMinutes: $estimatedDuration?->minutes(),
                    rule: $rule,
                );

                $this->activitySeriesRepository->save($newSeries);
                $occurrences = $this->materializer->materialize($newSeries, $now);

                $this->eventDispatcher->dispatch(ActivitySeriesUpdated::now(
                    seriesId: $newSeries->id()->value(),
                    groupId: $newSeries->groupId()->value(),
                    actorId: $newSeries->createdBy()->value(),
                    title: $newSeries->title()->value(),
                    schedule: $newSeries->rule()->describe(),
                    split: true,
                ));

                return Result::success(new ActivitySeriesWithOccurrences($newSeries, $occurrences));
            }

            $ruleChanged = !$rule->equals($currentRule);

            if ($ruleChanged || $durationChanged) {
                $this->canceller->cancelFuture(
                    $series,
                    $now,
                    $command->actorId,
                    $now,
                    self::UPDATE_REASON,
                    releaseSlot: true,
                );
                $series->updateRule($rule);
            }

            if ($templateChanged) {
                $series->updateTemplate(
                    title: $title,
                    description: $description,
                    meetingPoint: $meetingPoint,
                    route: $route,
                    estimatedDistance: $estimatedDistance,
                    estimatedDurationMinutes: $estimatedDuration?->minutes(),
                );
            }

            if ($templateChanged && !$ruleChanged && !$durationChanged) {
                $this->applyTemplateToFutureOccurrences(
                    $series,
                    $now,
                    $title,
                    $description,
                    $meetingPoint,
                    $route,
                    $estimatedDistance,
                );
            }

            $this->activitySeriesRepository->save($series);

            $occurrences = $ruleChanged || $durationChanged
                ? $this->materializer->materialize($series, $now)
                : [];

            $this->eventDispatcher->dispatch(ActivitySeriesUpdated::now(
                seriesId: $series->id()->value(),
                groupId: $series->groupId()->value(),
                actorId: $command->actorId->value(),
                title: $series->title()->value(),
                schedule: $series->rule()->describe(),
            ));

            return Result::success(new ActivitySeriesWithOccurrences($series, $occurrences));
        });
    }

    private function applyTemplateToFutureOccurrences(
        ActivitySeries $series,
        Instant $now,
        ActivityTitle $title,
        ?ActivityDescription $description,
        MeetingPoint $meetingPoint,
        ActivityRoute $route,
        EstimatedDistance $estimatedDistance,
    ): void {
        foreach ($this->activityRepository->findScheduledBySeries($series->id(), $now) as $activity) {
            if ($activity->seriesCustomized()) {
                continue;
            }

            $result = $activity->updateDetails(
                title: $title,
                description: $description,
                meetingPoint: $meetingPoint,
                route: $route,
                estimatedDistance: $estimatedDistance,
            );

            if ($result->isFailure()) {
                continue;
            }

            $this->activityRepository->save($activity);
        }
    }

    private static function localMidnight(DateTimeImmutable $date, string $timezone): Instant
    {
        return Instant::fromDateTime(
            new DateTimeImmutable($date->format('Y-m-d').' 00:00:00', new DateTimeZone($timezone)),
        );
    }
}

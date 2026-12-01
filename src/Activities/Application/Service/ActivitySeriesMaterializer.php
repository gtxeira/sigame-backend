<?php

declare(strict_types=1);

namespace App\Activities\Application\Service;

use App\Activities\Domain\Activity\Entity\Activity;
use App\Activities\Domain\Activity\Repository\ActivityRepositoryInterface;
use App\Activities\Domain\Activity\ValueObject\ActivityWindow;
use App\Activities\Domain\Activity\ValueObject\EstimatedDistance;
use App\Activities\Domain\Series\Entity\ActivitySeries;
use App\Activities\Domain\Series\Policy\ActivitySeriesPolicy;
use App\Activities\Domain\Series\Repository\ActivitySeriesRepositoryInterface;
use App\Shared\Domain\ValueObject\Instant;
use DateTimeImmutable;
use DateTimeZone;
use LogicException;

/**
 * Materializa ocorrências de uma série como atividades comuns.
 *
 * A operação é idempotente: a data local da ocorrência é a chave natural e o
 * índice único de `activities (series_id, occurrence_date)` protege contra
 * execuções concorrentes do scheduler.
 */
final readonly class ActivitySeriesMaterializer
{
    public function __construct(
        private ActivityRepositoryInterface $activityRepository,
        private ActivitySeriesRepositoryInterface $activitySeriesRepository,
    ) {
    }

    /**
     * @return list<Activity>
     */
    public function materialize(ActivitySeries $series, Instant $now): array
    {
        if (!$series->isActive()) {
            return [];
        }

        $existingCount = $this->activityRepository->countBySeries($series->id());
        $limit = ActivitySeriesPolicy::MAX_FUTURE_OCCURRENCES;

        if (null !== $series->maxOccurrences()) {
            $remaining = $series->maxOccurrences() - $existingCount;

            if ($remaining <= 0) {
                $this->endIfExhausted($series, $now);

                return [];
            }

            $limit = min($limit, $remaining);
        }

        $existingDates = array_fill_keys(
            $this->activityRepository->findOccurrenceDatesBySeries($series->id()),
            true,
        );

        $horizon = Instant::fromDateTime(
            $now->value()->modify(sprintf('+%d weeks', ActivitySeriesPolicy::HORIZON_WEEKS)),
        );

        $rule = $series->rule();
        $timezone = new DateTimeZone($rule->timezone());

        $candidates = $rule->occurrences(
            from: $now,
            to: $horizon,
            limit: $limit + count($existingDates),
        );

        $created = [];

        foreach ($candidates as $startsAt) {
            $localDate = $startsAt->formatInTimezone($timezone, 'Y-m-d');

            if (isset($existingDates[$localDate])) {
                continue;
            }

            $windowResult = ActivityWindow::fromStart($startsAt, $series->estimatedDurationMinutes());

            if ($windowResult->isInvalid()) {
                throw new LogicException('Janela inválida ao materializar ocorrência da série.');
            }

            $activity = Activity::create(
                groupId: $series->groupId(),
                createdBy: $series->createdBy(),
                title: $series->title(),
                description: $series->description(),
                window: $windowResult->value(),
                meetingPoint: $series->meetingPoint(),
                route: $series->route(),
                estimatedDistance: EstimatedDistance::fromMeters(
                    $series->estimatedDistanceMeters(),
                )->value(),
                seriesId: $series->id(),
                occurrenceDate: new DateTimeImmutable($localDate.' 00:00:00', new DateTimeZone('UTC')),
            );

            $this->activityRepository->save($activity);

            $existingDates[$localDate] = true;
            $created[] = $activity;

            if (count($created) >= $limit) {
                break;
            }
        }

        $this->endIfExhausted($series, $now);

        return $created;
    }

    /**
     * Encerra a série quando o limite de encontros ou a data final foi alcançado.
     */
    private function endIfExhausted(ActivitySeries $series, Instant $now): void
    {
        $maxOccurrences = $series->maxOccurrences();

        if (null !== $maxOccurrences
            && $this->activityRepository->countBySeries($series->id()) >= $maxOccurrences
        ) {
            if ($series->end($now, null, 'Número máximo de encontros alcançado.')) {
                $this->activitySeriesRepository->save($series);
            }

            return;
        }

        $endsOn = $series->rule()->endsOn();

        if (null === $endsOn) {
            return;
        }

        $today = new DateTimeImmutable(
            $now->formatInTimezone(new DateTimeZone($series->rule()->timezone()), 'Y-m-d').' 00:00:00',
            new DateTimeZone('UTC'),
        );

        if ($endsOn < $today && $series->end($now, null, 'Série concluída.')) {
            $this->activitySeriesRepository->save($series);
        }
    }
}

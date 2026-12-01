<?php

declare(strict_types=1);

use App\Activities\Domain\Series\ValueObject\RecurrenceFrequency;
use App\Activities\Domain\Series\ValueObject\RecurrenceRule;
use App\Shared\Domain\ValueObject\Instant;

/**
 * @param list<int> $weekdays
 */
function recurrenceRule(
    RecurrenceFrequency $frequency,
    int $interval,
    array $weekdays,
    string $startsOn = '2026-12-01',
    string $startTime = '19:00',
    ?string $endsOn = null,
    ?int $maxOccurrences = null,
    string $timezone = 'America/Sao_Paulo',
): RecurrenceRule {
    $result = RecurrenceRule::create(
        frequency: $frequency,
        interval: $interval,
        weekdays: $weekdays,
        startsOn: $startsOn,
        startTime: $startTime,
        endsOn: $endsOn,
        maxOccurrences: $maxOccurrences,
        timezone: $timezone,
    );

    expect($result->isValid())->toBeTrue();

    return $result->value();
}

function recurrenceInstant(string $value): Instant
{
    return Instant::fromString($value)->value();
}

it('generates daily occurrences at the local start time', function () {
    $rule = recurrenceRule(RecurrenceFrequency::DAILY, 1, []);

    $occurrences = $rule->occurrences(
        from: recurrenceInstant('2026-12-01T00:00:00-03:00'),
        to: recurrenceInstant('2026-12-05T23:59:59-03:00'),
        limit: 10,
    );

    expect($occurrences)->toHaveCount(5)
        ->and($occurrences[0]->toIsoStringWithMilliseconds())->toBe('2026-12-01T22:00:00.000+00:00')
        ->and($occurrences[4]->toIsoStringWithMilliseconds())->toBe('2026-12-05T22:00:00.000+00:00');
});

it('applies the daily interval from the anchor date', function () {
    $rule = recurrenceRule(RecurrenceFrequency::DAILY, 3, []);

    $occurrences = $rule->occurrences(
        from: recurrenceInstant('2026-12-01T00:00:00-03:00'),
        to: recurrenceInstant('2026-12-12T23:59:59-03:00'),
        limit: 10,
    );

    expect(array_map(
        static fn (Instant $instant): string => $instant->formatInTimezone(new DateTimeZone('America/Sao_Paulo'), 'Y-m-d'),
        $occurrences,
    ))->toBe(['2026-12-01', '2026-12-04', '2026-12-07', '2026-12-10']);
});

it('generates every selected weekday in the weekly series', function () {
    $rule = recurrenceRule(RecurrenceFrequency::WEEKLY, 1, [2, 4]);

    $occurrences = $rule->occurrences(
        from: recurrenceInstant('2026-12-01T00:00:00-03:00'),
        to: recurrenceInstant('2026-12-20T23:59:59-03:00'),
        limit: 10,
    );

    expect(array_map(
        static fn (Instant $instant): string => $instant->formatInTimezone(new DateTimeZone('America/Sao_Paulo'), 'Y-m-d'),
        $occurrences,
    ))->toBe(['2026-12-01', '2026-12-03', '2026-12-08', '2026-12-10', '2026-12-15', '2026-12-17']);
});

it('skips weeks when the weekly interval is greater than one', function () {
    $rule = recurrenceRule(RecurrenceFrequency::WEEKLY, 2, [2]);

    $occurrences = $rule->occurrences(
        from: recurrenceInstant('2026-12-01T00:00:00-03:00'),
        to: recurrenceInstant('2027-01-05T23:59:59-03:00'),
        limit: 10,
    );

    expect(array_map(
        static fn (Instant $instant): string => $instant->formatInTimezone(new DateTimeZone('America/Sao_Paulo'), 'Y-m-d'),
        $occurrences,
    ))->toBe(['2026-12-01', '2026-12-15', '2026-12-29']);
});

it('stops at the end date and respects the requested limit', function () {
    $rule = recurrenceRule(RecurrenceFrequency::DAILY, 1, [], endsOn: '2026-12-03');

    $occurrences = $rule->occurrences(
        from: recurrenceInstant('2026-12-01T00:00:00-03:00'),
        to: recurrenceInstant('2026-12-31T23:59:59-03:00'),
        limit: 10,
    );

    expect($occurrences)->toHaveCount(3);

    $limited = $rule->occurrences(
        from: recurrenceInstant('2026-12-01T00:00:00-03:00'),
        to: recurrenceInstant('2026-12-31T23:59:59-03:00'),
        limit: 2,
    );

    expect($limited)->toHaveCount(2);
});

it('recognizes valid occurrence dates', function () {
    $rule = recurrenceRule(RecurrenceFrequency::WEEKLY, 1, [2, 4], endsOn: '2026-12-15');

    expect($rule->isOccurrenceDate(new DateTimeImmutable('2026-12-03')))->toBeTrue()
        ->and($rule->isOccurrenceDate(new DateTimeImmutable('2026-12-02')))->toBeFalse()
        ->and($rule->isOccurrenceDate(new DateTimeImmutable('2026-12-17')))->toBeFalse();
});

it('describes the schedule in portuguese', function () {
    expect(recurrenceRule(RecurrenceFrequency::DAILY, 1, [])->describe())
        ->toBe('todos os dias às 19:00')
        ->and(recurrenceRule(RecurrenceFrequency::DAILY, 2, [], maxOccurrences: 10)->describe())
        ->toBe('a cada 2 dias às 19:00 em até 10 encontros')
        ->and(recurrenceRule(RecurrenceFrequency::WEEKLY, 1, [2, 4])->describe())
        ->toBe('todas as terças e quintas às 19:00')
        ->and(recurrenceRule(RecurrenceFrequency::WEEKLY, 2, [6], endsOn: '2027-02-25')->describe())
        ->toBe('a cada 2 semanas, sábados às 19:00 até 25/02/2027');
});

it('rejects invalid recurrence rules', function () {
    $dailyWithWeekdays = RecurrenceRule::create(
        frequency: RecurrenceFrequency::DAILY,
        interval: 1,
        weekdays: [2],
        startsOn: '2026-12-01',
        startTime: '19:00',
        endsOn: null,
        maxOccurrences: null,
        timezone: 'America/Sao_Paulo',
    );

    $weeklyWithoutWeekdays = RecurrenceRule::create(
        frequency: RecurrenceFrequency::WEEKLY,
        interval: 1,
        weekdays: [],
        startsOn: '2026-12-01',
        startTime: '19:00',
        endsOn: null,
        maxOccurrences: null,
        timezone: 'America/Sao_Paulo',
    );

    $invalidInterval = RecurrenceRule::create(
        frequency: RecurrenceFrequency::WEEKLY,
        interval: 5,
        weekdays: [2],
        startsOn: '2026-12-01',
        startTime: '19:00',
        endsOn: null,
        maxOccurrences: null,
        timezone: 'America/Sao_Paulo',
    );

    $invalidEnd = RecurrenceRule::create(
        frequency: RecurrenceFrequency::DAILY,
        interval: 1,
        weekdays: [],
        startsOn: '2026-12-10',
        startTime: '25:00',
        endsOn: '2026-12-01',
        maxOccurrences: 0,
        timezone: 'Mars/Base',
    );

    expect($dailyWithWeekdays->isInvalid())->toBeTrue()
        ->and($weeklyWithoutWeekdays->isInvalid())->toBeTrue()
        ->and($invalidInterval->isInvalid())->toBeTrue()
        ->and($invalidEnd->errors())->toHaveCount(4);
});

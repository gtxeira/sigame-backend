<?php

declare(strict_types=1);

namespace App\Activities\Application\Service;

use App\Activities\Domain\Series\ValueObject\RecurrenceFrequency;
use App\Activities\Domain\Series\ValueObject\RecurrenceRule;
use App\Shared\Domain\Error\DomainError;
use App\Shared\Domain\Error\ValidationErrors;

/**
 * Entrada de recorrência compartilhada pelos casos de uso da série.
 */
final readonly class ActivitySeriesRecurrenceInput
{
    /**
     * @param list<int> $byWeekday
     */
    public function __construct(
        public string $frequency,
        public int $interval,
        public array $byWeekday,
        public ?string $startTime = null,
        public ?string $endsOn = null,
        public ?int $maxOccurrences = null,
        public ?string $timezone = null,
    ) {
    }

    /**
     * @return array{0: ?RecurrenceRule, 1: list<DomainError>}
     */
    public function buildRule(string $startsOn, ?string $defaultStartTime = null): array
    {
        $frequency = RecurrenceFrequency::tryFrom($this->frequency);

        if (null === $frequency) {
            return [null, [
                ValidationErrors::invalidChoice(
                    'recurrence.frequency',
                    'Informe uma frequência válida: daily ou weekly.',
                ),
            ]];
        }

        $result = RecurrenceRule::create(
            frequency: $frequency,
            interval: $this->interval,
            weekdays: $this->byWeekday,
            startsOn: $startsOn,
            startTime: $this->startTime ?? $defaultStartTime ?? '',
            endsOn: $this->endsOn,
            maxOccurrences: $this->maxOccurrences,
            timezone: $this->timezone ?? RecurrenceRule::DEFAULT_TIMEZONE,
        );

        if ($result->isInvalid()) {
            return [null, $result->errors()];
        }

        return [$result->value(), []];
    }
}

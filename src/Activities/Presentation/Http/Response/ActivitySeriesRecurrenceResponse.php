<?php

declare(strict_types=1);

namespace App\Activities\Presentation\Http\Response;

use App\Activities\Domain\Series\ValueObject\RecurrenceRule;
use OpenApi\Attributes as OA;

#[OA\Schema(description: 'Regra de recorrência de uma série.')]
final readonly class ActivitySeriesRecurrenceResponse
{
    /**
     * @param list<int> $byWeekday
     */
    public function __construct(
        #[OA\Property(example: 'weekly')]
        public string $frequency,
        #[OA\Property(example: 1)]
        public int $interval,
        #[OA\Property(type: 'array', items: new OA\Items(type: 'integer'), example: [2, 4])]
        public array $byWeekday,
        #[OA\Property(format: 'date', example: '2026-12-01')]
        public string $startsOn,
        #[OA\Property(example: '19:00')]
        public string $startTime,
        #[OA\Property(example: 'America/Sao_Paulo')]
        public string $timezone,
        #[OA\Property(format: 'date', nullable: true, example: '2027-02-25')]
        public ?string $endsOn,
        #[OA\Property(nullable: true, example: 24)]
        public ?int $maxOccurrences,
        #[OA\Property(example: 'todas as terças e quintas às 19:00')]
        public string $description,
    ) {
    }

    public static function fromRule(RecurrenceRule $rule): self
    {
        return new self(
            frequency: $rule->frequency()->value,
            interval: $rule->interval(),
            byWeekday: $rule->weekdays(),
            startsOn: $rule->startsOn()->format('Y-m-d'),
            startTime: $rule->startTime(),
            timezone: $rule->timezone(),
            endsOn: $rule->endsOn()?->format('Y-m-d'),
            maxOccurrences: $rule->maxOccurrences(),
            description: $rule->describe(),
        );
    }
}

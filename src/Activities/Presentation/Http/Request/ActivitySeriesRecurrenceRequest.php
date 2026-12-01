<?php

declare(strict_types=1);

namespace App\Activities\Presentation\Http\Request;

use App\Activities\Application\Service\ActivitySeriesRecurrenceInput;
use OpenApi\Attributes as OA;

/**
 * Regra de recorrência recebida pela API.
 */
#[OA\Schema(description: 'Regra de recorrência de uma série de atividades.')]
final readonly class ActivitySeriesRecurrenceRequest
{
    /**
     * @param list<int> $byWeekday
     */
    public function __construct(
        #[OA\Property(description: 'Frequência: daily ou weekly.', example: 'weekly')]
        public string $frequency = '',
        #[OA\Property(description: 'Intervalo em dias (daily) ou semanas (weekly).', example: 1)]
        public int $interval = 1,
        #[OA\Property(
            description: 'Dias ISO (1 = segunda ... 7 = domingo); obrigatório em weekly.',
            type: 'array',
            items: new OA\Items(type: 'integer'),
            example: [2, 4],
        )]
        public array $byWeekday = [],
        #[OA\Property(description: 'Horário local no formato HH:MM; quando omitido, deriva de startsAt.', nullable: true, example: '19:00')]
        public ?string $startTime = null,
        #[OA\Property(description: 'Data final no formato AAAA-MM-DD.', nullable: true, example: '2027-02-25')]
        public ?string $endsOn = null,
        #[OA\Property(description: 'Número máximo de encontros materializados.', nullable: true, example: 24)]
        public ?int $maxOccurrences = null,
        #[OA\Property(description: 'Fuso IANA da série.', nullable: true, example: 'America/Sao_Paulo')]
        public ?string $timezone = null,
    ) {
    }

    public function toInput(): ActivitySeriesRecurrenceInput
    {
        return new ActivitySeriesRecurrenceInput(
            frequency: $this->frequency,
            interval: $this->interval,
            byWeekday: $this->byWeekday,
            startTime: $this->startTime,
            endsOn: $this->endsOn,
            maxOccurrences: $this->maxOccurrences,
            timezone: $this->timezone,
        );
    }
}

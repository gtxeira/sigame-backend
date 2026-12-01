<?php

declare(strict_types=1);

namespace App\Activities\Presentation\Http\Request;

use OpenApi\Attributes as OA;

/**
 * Dados para atualizar uma série de atividades.
 *
 * `effectiveFrom` ativa o modo "esta e as próximas": a série atual é encerrada
 * na véspera e uma nova série é criada a partir da data informada.
 */
#[OA\Schema(description: 'Dados para atualizar uma série de atividades.')]
final readonly class UpdateActivitySeriesRequest
{
    public function __construct(
        #[OA\Property(description: 'Título da atividade.', nullable: true, example: 'Corrida no Parque')]
        public ?string $title = null,
        #[OA\Property(description: 'Descrição opcional.', nullable: true)]
        public ?string $description = null,
        #[OA\Property(description: 'Ponto de encontro.', nullable: true, example: 'Portão principal do parque')]
        public ?string $meetingPoint = null,
        #[OA\Property(description: 'Ponto final ou trajeto.', nullable: true, example: 'Volta completa na pista externa')]
        public ?string $route = null,
        #[OA\Property(description: 'Distância estimada em metros.', nullable: true, example: 5000)]
        public ?int $estimatedDistanceMeters = null,
        #[OA\Property(description: 'Duração média estimada em minutos.', nullable: true, example: 60)]
        public ?int $estimatedDurationMinutes = null,
        #[OA\Property(ref: ActivitySeriesRecurrenceRequest::class, nullable: true)]
        public ?ActivitySeriesRecurrenceRequest $recurrence = null,
        #[OA\Property(description: 'Primeira ocorrência afetada no modo "esta e as próximas" (AAAA-MM-DD).', nullable: true, example: '2027-01-05')]
        public ?string $effectiveFrom = null,
    ) {
    }
}

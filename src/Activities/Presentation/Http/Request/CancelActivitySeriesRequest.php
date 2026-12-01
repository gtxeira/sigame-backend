<?php

declare(strict_types=1);

namespace App\Activities\Presentation\Http\Request;

use OpenApi\Attributes as OA;

/**
 * Dados para encerrar uma série de atividades.
 */
#[OA\Schema(description: 'Dados para encerrar uma série de atividades.')]
final readonly class CancelActivitySeriesRequest
{
    public function __construct(
        #[OA\Property(description: 'Motivo opcional do encerramento.', nullable: true, example: 'Mudança de horário do grupo.')]
        public ?string $reason = null,
    ) {
    }
}

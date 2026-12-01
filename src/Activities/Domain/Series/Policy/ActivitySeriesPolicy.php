<?php

declare(strict_types=1);

namespace App\Activities\Domain\Series\Policy;

/**
 * Limites operacionais das séries de atividades.
 *
 * A materialização é limitada por quantidade e por horizonte para manter a
 * lista do grupo curta e evitar linhas inúteis quando a série é encerrada.
 */
final class ActivitySeriesPolicy
{
    public const int HORIZON_WEEKS = 8;
    public const int MAX_FUTURE_OCCURRENCES = 14;
}

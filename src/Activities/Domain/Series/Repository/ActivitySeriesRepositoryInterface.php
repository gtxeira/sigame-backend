<?php

declare(strict_types=1);

namespace App\Activities\Domain\Series\Repository;

use App\Activities\Domain\Activity\ValueObject\ActivityGroupId;
use App\Activities\Domain\Series\Entity\ActivitySeries;
use App\Activities\Domain\Series\ValueObject\ActivitySeriesId;

/**
 * Porta de persistência do agregado ActivitySeries.
 */
interface ActivitySeriesRepositoryInterface
{
    public function save(ActivitySeries $series): void;

    public function findById(ActivitySeriesId $id): ?ActivitySeries;

    /**
     * Carrega a série com lock pessimista para decisões concorrentes.
     */
    public function findByIdForUpdate(ActivitySeriesId $id): ?ActivitySeries;

    /**
     * @return list<ActivitySeries>
     */
    public function findByGroup(ActivityGroupId $groupId): array;

    /**
     * Séries ativas que o scheduler deve materializar.
     *
     * @return list<ActivitySeries>
     */
    public function findActive(): array;

    /**
     * @template T
     *
     * @param callable(): T $operation
     *
     * @return T
     */
    public function transactional(callable $operation): mixed;
}

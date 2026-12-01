<?php

declare(strict_types=1);

namespace App\Activities\Infrastructure\Persistence\Doctrine\Repository;

use App\Activities\Domain\Activity\ValueObject\ActivityGroupId;
use App\Activities\Domain\Series\Entity\ActivitySeries;
use App\Activities\Domain\Series\Repository\ActivitySeriesRepositoryInterface;
use App\Activities\Domain\Series\ValueObject\ActivitySeriesId;
use App\Activities\Domain\Series\ValueObject\SeriesStatus;
use App\Shared\Infrastructure\Persistence\AbstractRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\Persistence\ManagerRegistry;
use SortDirection;

/**
 * Implementação Doctrine do repositório de séries de atividades.
 *
 * @extends AbstractRepository<ActivitySeries>
 */
final class DoctrineActivitySeriesRepository extends AbstractRepository implements ActivitySeriesRepositoryInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ActivitySeries::class);
    }

    public function save(ActivitySeries $series): void
    {
        $entityManager = $this->getEntityManager();
        $entityManager->persist($series);
        $entityManager->flush();
    }

    public function findById(ActivitySeriesId $id): ?ActivitySeries
    {
        return $this->find($id->value());
    }

    public function findByIdForUpdate(ActivitySeriesId $id): ?ActivitySeries
    {
        return $this->createQueryBuilder('s')
            ->where('s.id = :id')
            ->setParameter('id', $id->value())
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getOneOrNullResult();
    }

    public function findByGroup(ActivityGroupId $groupId): array
    {
        /** @var list<ActivitySeries> $series */
        $series = $this->createQueryBuilder('s')
            ->where('s.groupId = :groupId')
            ->setParameter('groupId', $groupId, 'activity_group_id')
            ->orderBy('s.createdAt', SortDirection::Descending)
            ->getQuery()
            ->getResult();

        return $series;
    }

    public function findActive(): array
    {
        /** @var list<ActivitySeries> $series */
        $series = $this->createQueryBuilder('s')
            ->where('s.status = :status')
            ->setParameter('status', SeriesStatus::ACTIVE->value)
            ->orderBy('s.createdAt', SortDirection::Ascending)
            ->getQuery()
            ->getResult();

        return $series;
    }

    public function transactional(callable $operation): mixed
    {
        $entityManager = $this->getEntityManager();

        if ($entityManager->getConnection()->isTransactionActive()) {
            return $operation();
        }

        return $entityManager->wrapInTransaction($operation);
    }
}

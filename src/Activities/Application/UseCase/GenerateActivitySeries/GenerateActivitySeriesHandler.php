<?php

declare(strict_types=1);

namespace App\Activities\Application\UseCase\GenerateActivitySeries;

use App\Activities\Application\Service\ActivitySeriesMaterializer;
use App\Activities\Domain\Series\Repository\ActivitySeriesRepositoryInterface;
use App\Shared\Application\Group\GroupAccessReaderInterface;
use App\Shared\Domain\ValueObject\Instant;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Throwable;

/**
 * Materializa as próximas ocorrências de todas as séries ativas.
 *
 * Séries de grupos que não aceitam atividades (por exemplo, em formação) são
 * puladas até o grupo voltar a `ACTIVE`. A operação é idempotente.
 */
#[AsMessageHandler]
final readonly class GenerateActivitySeriesHandler
{
    public function __construct(
        private ActivitySeriesRepositoryInterface $activitySeriesRepository,
        private ActivitySeriesMaterializer $materializer,
        private GroupAccessReaderInterface $groupAccessReader,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(GenerateActivitySeriesMessage $message): int
    {
        $now = Instant::now();
        $created = 0;

        foreach ($this->activitySeriesRepository->findActive() as $series) {
            try {
                $group = $this->groupAccessReader->snapshot(
                    $series->groupId()->value(),
                    $series->createdBy()->value(),
                );

                if (null === $group || !$group->acceptsActivities) {
                    continue;
                }

                $created += count($this->activitySeriesRepository->transactional(
                    fn (): array => $this->materializer->materialize($series, $now),
                ));
            } catch (Throwable $exception) {
                $this->logger->error('Falha ao materializar série de atividades.', [
                    'seriesId' => $series->id()->value(),
                    'exception' => $exception,
                ]);
            }
        }

        return $created;
    }
}

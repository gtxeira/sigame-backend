<?php

declare(strict_types=1);

namespace App\Activities\Domain\Series\ValueObject;

use App\Shared\Domain\Error\DomainError;
use App\Shared\Domain\Error\ValidationErrors;
use App\Shared\Domain\Functional\ValidationResult;
use App\Shared\Domain\ValueObject\Instant;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * Regra de recorrência de uma série de atividades.
 *
 * A regra trabalha em datas locais do fuso da série e materializa instantes em
 * UTC. A geração é sempre limitada por um horizonte para não criar linhas
 * demais quando a série muda ou termina.
 */
final readonly class RecurrenceRule
{
    public const string DEFAULT_TIMEZONE = 'America/Sao_Paulo';
    public const int MAX_INTERVAL_DAILY = 7;
    public const int MAX_INTERVAL_WEEKLY = 4;
    public const int MAX_OCCURRENCES = 104;

    /** @var array<int, string> */
    private const array WEEKDAY_NAMES = [
        1 => 'segundas',
        2 => 'terças',
        3 => 'quartas',
        4 => 'quintas',
        5 => 'sextas',
        6 => 'sábados',
        7 => 'domingos',
    ];

    /**
     * @param list<int> $weekdays dias ISO (1 = segunda ... 7 = domingo)
     */
    private function __construct(
        private RecurrenceFrequency $frequency,
        private int $interval,
        private array $weekdays,
        private DateTimeImmutable $startsOn,
        private string $startTime,
        private string $timezone,
        private ?DateTimeImmutable $endsOn,
        private ?int $maxOccurrences,
    ) {
    }

    /**
     * @param list<int> $weekdays
     *
     * @return ValidationResult<self>
     */
    public static function create(
        RecurrenceFrequency $frequency,
        int $interval,
        array $weekdays,
        string $startsOn,
        string $startTime,
        ?string $endsOn,
        ?int $maxOccurrences,
        string $timezone,
    ): ValidationResult {
        $errors = [];

        try {
            new DateTimeZone($timezone);
        } catch (Throwable) {
            $errors[] = ValidationErrors::invalidChoice(
                'recurrence.timezone',
                'O fuso horário informado é inválido.',
            );
        }

        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $startTime)) {
            $errors[] = ValidationErrors::invalidFormat(
                'recurrence.startTime',
                'Informe o horário no formato HH:MM.',
            );
        }

        $startDate = self::parseDate($startsOn);

        if (null === $startDate) {
            $errors[] = ValidationErrors::invalidFormat(
                'recurrence.startsOn',
                'Informe a data inicial no formato AAAA-MM-DD.',
            );
        }

        $endDate = null;

        if (null !== $endsOn && '' !== trim($endsOn)) {
            $endDate = self::parseDate($endsOn);

            if (null === $endDate) {
                $errors[] = ValidationErrors::invalidFormat(
                    'recurrence.endsOn',
                    'Informe a data final no formato AAAA-MM-DD.',
                );
            } elseif (null !== $startDate && $endDate < $startDate) {
                $errors[] = ValidationErrors::invalidChoice(
                    'recurrence.endsOn',
                    'A data final deve ser igual ou posterior à data inicial.',
                );
            }
        }

        $maximumInterval = RecurrenceFrequency::DAILY === $frequency
            ? self::MAX_INTERVAL_DAILY
            : self::MAX_INTERVAL_WEEKLY;

        if ($interval < 1 || $interval > $maximumInterval) {
            $errors[] = ValidationErrors::numberOutOfRange(
                'recurrence.interval',
                sprintf('O intervalo deve estar entre 1 e %d.', $maximumInterval),
            );
        }

        $normalizedWeekdays = self::normalizeWeekdays($weekdays, $errors);

        if (RecurrenceFrequency::DAILY === $frequency && [] !== $weekdays) {
            $errors[] = ValidationErrors::invalidChoice(
                'recurrence.byWeekday',
                'Os dias da semana não se aplicam à recorrência diária.',
            );
        }

        if (RecurrenceFrequency::WEEKLY === $frequency && [] === $normalizedWeekdays) {
            $errors[] = ValidationErrors::fieldRequired(
                'recurrence.byWeekday',
                'Informe ao menos um dia da semana.',
            );
        }

        if (null !== $maxOccurrences && ($maxOccurrences < 1 || $maxOccurrences > self::MAX_OCCURRENCES)) {
            $errors[] = ValidationErrors::numberOutOfRange(
                'recurrence.maxOccurrences',
                sprintf('O número de encontros deve estar entre 1 e %d.', self::MAX_OCCURRENCES),
            );
        }

        if ([] !== $errors) {
            /** @var ValidationResult<self> $result */
            $result = ValidationResult::invalid($errors);

            return $result;
        }

        /** @var DateTimeImmutable $startDate */
        /** @var DateTimeImmutable|null $endDate */
        /** @var ValidationResult<self> $result */
        $result = ValidationResult::valid(new self(
            frequency: $frequency,
            interval: $interval,
            weekdays: $normalizedWeekdays,
            startsOn: $startDate,
            startTime: $startTime,
            timezone: $timezone,
            endsOn: $endDate,
            maxOccurrences: $maxOccurrences,
        ));

        return $result;
    }

    /**
     * @param list<int> $weekdays
     */
    public static function restore(
        RecurrenceFrequency $frequency,
        int $interval,
        array $weekdays,
        DateTimeImmutable $startsOn,
        string $startTime,
        string $timezone,
        ?DateTimeImmutable $endsOn,
        ?int $maxOccurrences,
    ): self {
        return new self(
            frequency: $frequency,
            interval: $interval,
            weekdays: array_map(static fn (mixed $day): int => (int) $day, $weekdays),
            startsOn: self::dateOnly($startsOn),
            startTime: $startTime,
            timezone: $timezone,
            endsOn: null === $endsOn ? null : self::dateOnly($endsOn),
            maxOccurrences: $maxOccurrences,
        );
    }

    public function frequency(): RecurrenceFrequency
    {
        return $this->frequency;
    }

    public function interval(): int
    {
        return $this->interval;
    }

    /**
     * @return list<int>
     */
    public function weekdays(): array
    {
        return $this->weekdays;
    }

    public function startsOn(): DateTimeImmutable
    {
        return $this->startsOn;
    }

    public function startTime(): string
    {
        return $this->startTime;
    }

    public function timezone(): string
    {
        return $this->timezone;
    }

    public function endsOn(): ?DateTimeImmutable
    {
        return $this->endsOn;
    }

    public function maxOccurrences(): ?int
    {
        return $this->maxOccurrences;
    }

    public function firstOccurrence(): Instant
    {
        return $this->localStartOn($this->startsOn);
    }

    public function localStartOn(DateTimeImmutable $date): Instant
    {
        $local = new DateTimeImmutable(
            $date->format('Y-m-d').' '.$this->startTime.':00',
            new DateTimeZone($this->timezone),
        );

        return Instant::fromDateTime($local);
    }

    /**
     * Lista ocorrências entre dois instantes, respeitando o limite informado.
     *
     * @return list<Instant>
     */
    public function occurrences(Instant $from, Instant $to, int $limit): array
    {
        if ($limit <= 0) {
            return [];
        }

        $timezone = new DateTimeZone($this->timezone);
        $fromDate = self::dateOnly($from->inTimezone($timezone));
        $toDate = self::dateOnly($to->inTimezone($timezone));

        $cursor = $fromDate > $this->startsOn ? $fromDate : $this->startsOn;

        if (RecurrenceFrequency::WEEKLY === $this->frequency) {
            $cursor = $cursor->modify(sprintf('-%d days', 7 * $this->interval));
        }

        if ($cursor < $this->startsOn) {
            $cursor = $this->startsOn;
        }

        $occurrences = [];
        $guard = 0;

        while ($cursor <= $toDate) {
            if (++$guard > 4000) {
                break;
            }

            if (null !== $this->endsOn && $cursor > $this->endsOn) {
                break;
            }

            if ($this->matchesDate($cursor)) {
                $occurrence = $this->localStartOn($cursor);

                if (!$occurrence->isBefore($from) && !$occurrence->isAfter($to)) {
                    $occurrences[] = $occurrence;

                    if (count($occurrences) >= $limit) {
                        break;
                    }
                }
            }

            $cursor = $cursor->modify('+1 day');
        }

        return $occurrences;
    }

    public function isOccurrenceDate(DateTimeImmutable $date): bool
    {
        $date = self::dateOnly($date);

        if ($date < $this->startsOn) {
            return false;
        }

        if (null !== $this->endsOn && $date > $this->endsOn) {
            return false;
        }

        return $this->matchesDate($date);
    }

    public function equals(self $other): bool
    {
        return $this->frequency === $other->frequency
            && $this->interval === $other->interval
            && $this->weekdays === $other->weekdays
            && $this->startsOn->format('Y-m-d') === $other->startsOn->format('Y-m-d')
            && $this->startTime === $other->startTime
            && $this->timezone === $other->timezone
            && $this->endsOn?->format('Y-m-d') === $other->endsOn?->format('Y-m-d')
            && $this->maxOccurrences === $other->maxOccurrences;
    }

    /**
     * Descrição curta em PT-BR usada na API e nas notificações.
     */
    public function describe(): string
    {
        if (RecurrenceFrequency::DAILY === $this->frequency) {
            $base = 1 === $this->interval
                ? 'todos os dias'
                : sprintf('a cada %d dias', $this->interval);
        } else {
            $days = array_map(
                static fn (int $day): string => self::WEEKDAY_NAMES[$day],
                $this->weekdays,
            );

            $base = 1 === $this->interval
                ? 'todas as '.self::joinDays($days)
                : sprintf('a cada %d semanas, %s', $this->interval, self::joinDays($days));
        }

        $description = sprintf('%s às %s', $base, $this->startTime);

        if (null !== $this->endsOn) {
            $description .= sprintf(' até %s', $this->endsOn->format('d/m/Y'));
        }

        if (null !== $this->maxOccurrences) {
            $description .= sprintf(' em até %d encontros', $this->maxOccurrences);
        }

        return $description;
    }

    private function matchesDate(DateTimeImmutable $date): bool
    {
        $diff = $this->startsOn->diff($date);

        if (1 === $diff->invert) {
            return false;
        }

        $days = (int) $diff->days;

        if (RecurrenceFrequency::DAILY === $this->frequency) {
            return 0 === $days % $this->interval;
        }

        if (!in_array((int) $date->format('N'), $this->weekdays, true)) {
            return false;
        }

        return 0 === intdiv($days, 7) % $this->interval;
    }

    /**
     * @param list<string> $days
     */
    private static function joinDays(array $days): string
    {
        if (1 === count($days)) {
            return $days[0];
        }

        $last = array_pop($days);

        return implode(', ', $days).' e '.$last;
    }

    /**
     * @param list<int>         $weekdays
     * @param list<DomainError> $errors
     *
     * @return list<int>
     */
    private static function normalizeWeekdays(array $weekdays, array &$errors): array
    {
        $normalized = [];

        foreach ($weekdays as $day) {
            $day = (int) $day;

            if ($day < 1 || $day > 7) {
                $errors[] = ValidationErrors::invalidChoice(
                    'recurrence.byWeekday',
                    'Os dias da semana devem estar entre 1 (segunda) e 7 (domingo).',
                );

                continue;
            }

            $normalized[$day] = $day;
        }

        ksort($normalized);

        return array_values($normalized);
    }

    private static function parseDate(string $value): ?DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('UTC'));

        if (false === $date) {
            return null;
        }

        $errors = DateTimeImmutable::getLastErrors();

        if (false !== $errors && (0 < $errors['warning_count'] || 0 < $errors['error_count'])) {
            return null;
        }

        return $date;
    }

    private static function dateOnly(DateTimeImmutable $date): DateTimeImmutable
    {
        return new DateTimeImmutable($date->format('Y-m-d').' 00:00:00', new DateTimeZone('UTC'));
    }
}

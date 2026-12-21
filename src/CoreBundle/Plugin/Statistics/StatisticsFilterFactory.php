<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Plugin\Statistics;

use DateTimeImmutable;
use DateTimeZone;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Repository\SportRepository;
use Runalyze\Bundle\CoreBundle\Repository\TrainingRepository;
use Runalyze\Parameter\Application\Timezone;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class StatisticsFilterFactory
{
    private const int ALL = -1;

    public function __construct(
        private ClockInterface $clock,
        private SportRepository $sportRepository,
        private TrainingRepository $trainingRepository,
        private TranslatorInterface $translator
    ) {}

    /**
     * @param InputBag<covariant string|int|float|bool|null> $query
     * @return array{sport: int, year: int, sports: array<int, string>, years: array<int, string>, from: ?int, until: ?int}
     */
    public function fromQuery(
        Account $account,
        InputBag $query,
        int $defaultSport = self::ALL,
        ?int $defaultYear = null
    ): array {
        $sportParameter = $query->getString('sport');
        $sport = is_numeric($sportParameter) ? (int) $sportParameter : $defaultSport;

        $sports = [
            self::ALL => $this->translator->trans('All'),
        ];
        foreach ($this->sportRepository->findAllFor($account) as $availableSport) {
            $sports[(int) $availableSport->getId()] = $availableSport->getName();
        }

        if (! isset($sports[$sport])) {
            $sport = self::ALL;
        }

        return [
            'sport' => $sport,
            'sports' => $sports,
        ] + $this->periodFromQuery($account, $query, $defaultYear);
    }

    /**
     * @param InputBag<covariant string|int|float|bool|null> $query
     * @return array{year: int, years: array<int, string>, from: ?int, until: ?int}
     */
    public function periodFromQuery(Account $account, InputBag $query, ?int $defaultYear = null): array
    {
        $yearParameter = $query->getString('jahr');

        $today = $this->todayFor($account);
        $currentYear = (int) $today->format('Y');
        $firstActivity = $this->trainingRepository->getStartTime($account);
        $firstYear = $firstActivity === null ? $currentYear : min($currentYear, (int) gmdate('Y', $firstActivity));

        $years = [
            self::ALL => $this->translator->trans('All years'),
            6 => $this->translator->trans('Last 6 months'),
            12 => $this->translator->trans('Last 12 months'),
        ];
        for ($availableYear = $currentYear; $availableYear >= $firstYear; --$availableYear) {
            $years[$availableYear] = (string) $availableYear;
        }

        $defaultYear ??= $currentYear;
        $year = is_numeric($yearParameter) ? (int) $yearParameter : $defaultYear;
        if (! isset($years[$year]) && ($year < 1000 || $year > 9999)) {
            $year = $defaultYear;
        }

        $from = null;
        $until = null;
        if ($year === 6 || $year === 12) {
            // The legacy rolling windows exclude the first month's exact midnight.
            $from = $today->modify(sprintf('first day of -%d months', $year - 1))->getTimestamp() + 1;
        } elseif ($year !== self::ALL) {
            $from = $today->setDate($year, 1, 1)->getTimestamp();
            $until = $today->setDate($year + 1, 1, 1)->getTimestamp();
        }

        return [
            'year' => $year,
            'years' => $years,
            'from' => $from,
            'until' => $until,
        ];
    }

    public function todayFor(Account $account): DateTimeImmutable
    {
        // Activity timestamps represent local calendar dates in UTC, without an offset.
        $timezone = $account->getTimezone();
        $timezoneName = Timezone::isValidValue($timezone) ? Timezone::getFullNameByEnum($timezone) : date_default_timezone_get();
        $localDate = $this->clock->now()->setTimezone(new DateTimeZone($timezoneName))->format('Y-m-d');

        return new DateTimeImmutable($localDate, new DateTimeZone('UTC'));
    }
}

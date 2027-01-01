<?php

declare(strict_types=1);

namespace Runalyze\Plugins\Statistics\BestEfforts;

use App\Component\Activity\BestEffort\BestEffortReader;
use App\Component\Activity\BestEffort\CriticalSpeed;
use App\Component\Activity\PaceFormatter;
use App\Component\Activity\Value\Duration;
use App\Component\Activity\Value\SignedDifference;
use App\Component\Chart\ChartColor;
use App\Component\Chart\ChartDefinition;
use App\Component\Date\CalendarNames;
use App\Entity\Sport;
use DateTimeImmutable;
use JsonException;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @phpstan-import-type Effort from BestEffortStatisticsPresenter
 */
final readonly class CriticalSpeedPresenter
{
    private const int MONTHS_PER_YEAR = 12;

    public function __construct(
        private BestEffortReader $reader,
        private TranslatorInterface $translator
    ) {}

    /**
     * @param array<int, Effort> $efforts best times of the period by distance
     * @param array<int, Effort> $comparedEfforts best times of the compared period by distance
     * @return array{value: string, unit: string, change: SignedDifference|string|null}|null null if a distance is missing
     */
    public function figure(Sport $sport, array $efforts, array $comparedEfforts): ?array
    {
        $value = static fn (array $effort): float => $effort['value'];
        $pace = CriticalSpeed::pace(array_map($value, $efforts));
        if ($pace === null) {
            return null;
        }

        $formatter = PaceFormatter::forSport($sport);

        return [
            'value' => $formatter->value($pace),
            'unit' => $sport->getSpeedUnit()->getAppendix(),
            'change' => $this->change($sport, $pace, CriticalSpeed::pace(array_map($value, $comparedEfforts))),
        ];
    }

    /**
     * Two years lie on top of each other, other periods are not compared.
     *
     * @param int|null $year null for a period that is not a calendar year
     * @param int|null $from first timestamp of the period, null starts with the first effort
     * @return array{id: string, width: int, height: int, specification: string}
     * @throws JsonException
     */
    public function chart(Sport $sport, int $accountId, string $label, ?int $year, ?int $comparedYear, ?int $from, DateTimeImmutable $today): array
    {
        $sportId = (int) $sport->getId();
        $paces = [];
        if ($year === null) {
            $efforts = $this->reader->findGradeAdjustedTimes($accountId, $sportId, CriticalSpeed::DISTANCES, $from === null ? null : $from - CriticalSpeed::DAYS * 86400);
            $months = $this->months($today->setTimestamp($from ?? $efforts[0]['time'] ?? $today->getTimestamp()), $today);
            $paces[$label] = CriticalSpeed::paceByMonth($efforts, $months, $today);
            $categories = array_map(fn (DateTimeImmutable $month): string => $this->monthName($month) . $month->format(' y'), $months);
        } else {
            $months = [];
            foreach (array_filter([$year, $comparedYear]) as $shownYear) {
                $january = $today->setDate($shownYear, 1, 1);
                $months = $this->months($january, $january->modify('+11 months'));
                $paces[$shownYear] = CriticalSpeed::paceByMonth($this->reader->findGradeAdjustedTimes(
                    $accountId,
                    $sportId,
                    CriticalSpeed::DISTANCES,
                    $january->getTimestamp() - CriticalSpeed::DAYS * 86400,
                    $january->modify('+1 year')->getTimestamp()
                ), $months, $today);
            }

            $categories = array_map($this->monthName(...), $months);
        }

        $unit = $sport->getSpeedUnit();
        $series = [];
        foreach ($paces as $name => $values) {
            $series[] = [
                'name' => (string) $name,
                'color' => $series === [] ? ChartColor::Blue : ChartColor::Zone3,
                'showPoints' => count($values) <= 2 * self::MONTHS_PER_YEAR,
                'symbolSize' => 7,
                // The selected year is drawn above the compared one.
                'z' => $series === [] ? 3 : 2,
                'data' => array_map(
                    static fn (int $index, ?float $pace): array => [$index, $pace === null ? null : round($unit->fromBaseUnit($pace), 2)],
                    array_keys($values),
                    $values
                ),
            ];
        }

        return new ChartDefinition('best-efforts-critical-speed', 960, 280, [
            'type' => 'category',
            'categories' => $categories,
        ], [[
            // Faster is always at the top.
            'inverse' => $unit->isTimeFormat(),
            'splitLine' => true,
            'formatter' => $unit->isTimeFormat() ? [
                'kind' => 'pace-seconds',
                'unit' => $unit->getAppendix(),
            ] : [
                'decimals' => 1,
                'unit' => $unit->getAppendix(),
            ],
        ]], $series)->templateData();
    }

    private function change(Sport $sport, float $pace, ?float $comparedPace): SignedDifference|string|null
    {
        if ($comparedPace === null) {
            return null;
        }

        // The difference has to match the rounded values.
        $unit = $sport->getSpeedUnit();
        $isTime = $unit->isTimeFormat();
        $decimals = $isTime ? 0 : 1;
        $difference = round(round($unit->fromBaseUnit($pace), $decimals) - round($unit->fromBaseUnit($comparedPace), $decimals), $decimals);
        if ($difference === 0.0) {
            return '±0';
        }

        return new SignedDifference(
            ($difference < 0) === $isTime,
            ($difference > 0 ? '+' : '−') . ($isTime ? Duration::format(abs($difference)) : number_format(abs($difference), 1, ',', ''))
        );
    }

    /**
     * @return non-empty-list<DateTimeImmutable> first days
     */
    private function months(DateTimeImmutable $first, DateTimeImmutable $last): array
    {
        $month = $first->modify('first day of this month midnight');
        $months = [$month];
        while (($month = $month->modify('+1 month')) <= $last) {
            $months[] = $month;
        }

        return $months;
    }

    private function monthName(DateTimeImmutable $month): string
    {
        return CalendarNames::shortMonth($this->translator, (int) $month->format('n'));
    }
}

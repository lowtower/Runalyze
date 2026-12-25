<?php

declare(strict_types=1);

namespace Runalyze\Plugins\Statistics\Wetter;

use Runalyze\Bundle\CoreBundle\Component\Chart\ChartDefinition;
use Runalyze\Bundle\CoreBundle\Component\Date\CalendarNames;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Plugin\Statistics\StatisticsFilterFactory;
use Runalyze\Bundle\CoreBundle\Repository\TrainingRepository;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;
use Runalyze\Metrics\Temperature\Unit\AbstractTemperatureUnit;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class TemperatureWindowPresenter
{
    public function __construct(
        private StatisticsFilterFactory $filterFactory,
        private TrainingRepository $trainingRepository,
        private ConfigurationManager $configurationManager,
        private TranslatorInterface $translator
    ) {}

    /**
     * @param InputBag<covariant string|int|float|bool|null> $query
     * @return array<string, mixed>
     */
    public function present(Account $account, InputBag $query): array
    {
        $requested = $query->getString('y');
        $period = $this->filterFactory->periodFromQuery($account, new InputBag([
            'jahr' => preg_match('/^[1-9][0-9]{3}$/D', $requested) ? $requested : '',
        ]));
        $years = array_filter($period['years'], static fn (int $year): bool => $year >= 1000, ARRAY_FILTER_USE_KEY);
        $year = $period['year'];
        $from = $period['from'];
        $until = $period['until'];
        assert($from !== null && $until !== null);
        $unit = $this->configurationManager->getList($account)->getUnitSystem()->getTemperatureUnit();

        $points = [];
        foreach ($this->trainingRepository->findAverageTemperaturesByDayFor($account, $from, $until) as $row) {
            $points[] = [(int) $row['dayStart'] * 1000, round($unit->fromBaseUnit((float) $row['temperature']), 1)];
        }

        $daily = $this->chart('year' . $year, $unit, 0, [
            'type' => 'time',
            'min' => $from * 1000,
            'max' => $until * 1000 - 1,
            'formatter' => [
                'kind' => 'date',
                'timeZone' => 'UTC',
            ],
        ], $points === [] ? [] : [[
            'name' => $this->translator->trans('Temperatures') . ' ' . $year,
            'data' => $points,
            'showPoints' => true,
        ]]);

        return [
            'year' => $year,
            'years' => $years,
            'plots' => [
                $this->averagePlot($account, $unit, $years),
                $daily,
            ],
        ];
    }

    /**
     * @param array<int, string> $years
     * @return array{id: string, chart: array{id: string, width: int, height: int, specification: string}|null}
     */
    private function averagePlot(Account $account, AbstractTemperatureUnit $unit, array $years): array
    {
        $labels = [];
        for ($i = 0; $i < 12; ++$i) {
            $labels[] = CalendarNames::shortMonth($this->translator, $i + 1);
        }

        $months = [];
        foreach ($this->trainingRepository->findAverageTemperaturesByMonthFor($account) as $row) {
            $year = (int) $row['year'];
            if (isset($years[$year])) {
                $months[$year] ??= array_fill(0, 12, null);
                $months[$year][(int) $row['month'] - 1] = round($unit->fromBaseUnit((float) $row['temperature']), 1);
            }
        }

        $series = [];
        foreach ($months as $year => $temperatures) {
            $points = [];
            foreach ($temperatures as $month => $temperature) {
                $points[] = [$month, $temperature];
            }

            $series[] = [
                'name' => (string) $year,
                'data' => $points,
                'showPoints' => true,
            ];
        }

        return $this->chart('average', $unit, 1, [
            'type' => 'category',
            'categories' => $labels,
        ], $series);
    }

    /**
     * @param array<string, mixed> $xAxis
     * @param list<array{name: string, data: list<array{int, float|null}>, showPoints: bool}> $series
     * @return array{id: string, chart: array{id: string, width: int, height: int, specification: string}|null}
     */
    private function chart(string $id, AbstractTemperatureUnit $unit, int $decimals, array $xAxis, array $series): array
    {
        if ($series === []) {
            return [
                'id' => $id,
                'chart' => null,
            ];
        }

        $freezing = (float) $unit->fromBaseUnit(0);
        $series[0]['markings'] = [
            [
                'axis' => 'y',
                'from' => $freezing,
            ],
            [
                'axis' => 'y',
                'from' => (float) $unit->fromBaseUnit(-99),
                'to' => $freezing,
            ],
        ];

        return [
            'id' => $id,
            'chart' => new ChartDefinition($id, 780, 240, $xAxis, [[
                'minInterval' => 5,
                'formatter' => [
                    'unit' => $unit->getAppendix(),
                    'decimals' => $decimals,
                ],
            ]], $series)->templateData(),
        ];
    }
}

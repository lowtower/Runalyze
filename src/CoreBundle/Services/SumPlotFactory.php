<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services;

use InvalidArgumentException;
use Runalyze\Bundle\CoreBundle\Component\Chart\ChartDefinition;
use Runalyze\Bundle\CoreBundle\Component\Chart\Sum\MonthlySumChartData;
use Runalyze\Bundle\CoreBundle\Component\Chart\Sum\WeeklySumChartData;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Repository\TrainingRepository;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class SumPlotFactory
{
    public function __construct(
        private TranslatorInterface $translator,
        private TrainingRepository $trainingRepository
    ) {}

    /**
     * @param InputBag<covariant string|int|float|bool|null> $query
     * @return array<string, mixed>
     * @throws InvalidArgumentException if the account has not been persisted
     */
    public function create(Account $account, InputBag $query, string $navigationUrl): array
    {
        $accountId = $account->getId();
        if ($accountId === null) {
            throw new InvalidArgumentException('Cannot create a sum chart for an account without an ID.');
        }

        $startTime = $this->trainingRepository->getStartTime($account);
        $plot = $query->getString('type') === 'week'
            ? new WeeklySumChartData($accountId, $query, $navigationUrl, 'week', $startTime, $this->translator)
            : new MonthlySumChartData($accountId, $query, $navigationUrl, 'month', $startTime, $this->translator);
        $data = $plot->chartData();
        $presentation = $plot->templateData();

        if ($data === null) {
            return [
                ...$presentation,
                'chart' => null,
                'error' => $this->translator->trans('There are no data for this timerange.'),
            ];
        }

        $series = [];
        $names = [];
        $totals = [];

        foreach ($data['series'] as $item) {
            $label = $item['name'] === '' ? '?' : $item['name'];
            $name = $label;
            $suffix = 2;
            while (isset($names[$name])) {
                $name = $label . ' (' . $suffix++ . ')';
            }

            $names[$name] = true;
            foreach ($item['data'] as [$index, $value]) {
                $totals[$index] = ($totals[$index] ?? 0.0) + $value;
            }

            $series[] = [
                ...$item,
                'name' => $name,
                'type' => 'bar',
                'stack' => 'activity-totals',
            ];
        }

        $markings = [];
        $annotations = [];
        $maximum = max([10.0, ...array_values($totals)]);

        foreach ($data['lines'] as $line) {
            $maximum = max($maximum, $line['value']);
            $markings[] = [
                'axis' => 'y',
                'from' => $line['value'],
                'color' => '#999',
            ];
            $annotations[] = [
                'x' => $line['index'],
                'y' => $line['value'],
                'text' => html_entity_decode($line['label'], ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                'offsetY' => -10,
            ];
        }

        $series[0]['markings'] = $markings;
        $series[0]['annotations'] = $annotations;
        $chart = new ChartDefinition(
            $data['id'],
            800,
            500,
            [
                'type' => 'category',
                'categories' => $data['categories'],
            ],
            [[
                'min' => 0,
                'max' => 10 * ceil($maximum / 10),
                ...($data['minInterval'] === null ? [] : [
                    'minInterval' => $data['minInterval'],
                ]),
                'formatter' => [
                    'unit' => $data['unit'],
                ],
            ]],
            $series
        );

        return [
            ...$presentation,
            'chart' => $chart->templateData(),
        ];
    }
}

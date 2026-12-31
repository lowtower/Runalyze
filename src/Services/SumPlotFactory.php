<?php

declare(strict_types=1);

namespace App\Services;

use App\Component\Account\AccountLocalDate;
use App\Component\Chart\ChartColor;
use App\Component\Chart\ChartDefinition;
use App\Component\Chart\Sum\MonthlySumChartData;
use App\Component\Chart\Sum\SumChartQuery;
use App\Component\Chart\Sum\WeeklySumChartData;
use App\Component\Dataset\DbalDatasetMetadata;
use App\Entity\Account;
use App\Repository\TrainingRepository;
use App\Services\Configuration\ConfigurationManager;
use Doctrine\DBAL\Connection;
use InvalidArgumentException;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class SumPlotFactory
{
    public function __construct(
        private TranslatorInterface $translator,
        private TrainingRepository $trainingRepository,
        private Connection $connection,
        private ConfigurationManager $configurationManager,
        #[Autowire(param: 'app.database_prefix')]
        private string $databasePrefix,
        private ClockInterface $clock
    ) {}

    /**
     * @param InputBag<covariant string|int|float|bool|null> $query
     * @return array<string, mixed>
     * @throws InvalidArgumentException if the account has not been persisted
     */
    public function create(Account $account, InputBag $query, string $navigationUrl, bool $isShared = false): array
    {
        $accountId = $account->getId();
        if ($accountId === null) {
            throw new InvalidArgumentException('Cannot create a sum chart for an account without an ID.');
        }

        $configuration = $this->configurationManager->getList($account);
        $onlyPublic = $isShared && ! $configuration->getPrivacy()->isListShowingAllActivities();
        $startTime = $this->trainingRepository->getStartTime($account, $onlyPublic);
        $metadata = new DbalDatasetMetadata($this->connection, $accountId, $this->databasePrefix);
        $queryData = new SumChartQuery($this->connection, $accountId, $this->databasePrefix, $onlyPublic);
        $now = AccountLocalDate::fromInstant($account, $this->clock->now());
        $plot = $query->getString('type') === 'week'
            ? new WeeklySumChartData($query, $navigationUrl, 'week', $startTime, $this->translator, $metadata, $queryData, $configuration, $now, $onlyPublic)
            : new MonthlySumChartData($query, $navigationUrl, 'month', $startTime, $this->translator, $metadata, $queryData, $configuration, $now, $onlyPublic);
        $data = $plot->chartData();
        $presentation = $plot->templateData();

        if ($data === null) {
            return [
                ...$presentation,
                'chart' => null,
                'error' => $this->translator->trans('There are no data for this timerange.'),
            ];
        }

        $markings = [];
        $annotations = [];

        foreach ($data['lines'] as $line) {
            $markings[] = [
                'axis' => 'y',
                'from' => $line['value'],
                'color' => ChartColor::Outline->value,
            ];
            $annotations[] = [
                'x' => $line['index'],
                'y' => $line['value'],
                'text' => html_entity_decode($line['label'], ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                'offsetY' => -10,
                ...($line['index'] === count($data['categories']) - 1 ? [
                    'align' => 'right',
                ] : []),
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
                ...($series === [] ? [
                    'markings' => $markings,
                    'annotations' => $annotations,
                ] : []),
            ];
        }

        $maximum = max([10.0, ...array_values($totals), ...array_column($data['lines'], 'value')]);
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

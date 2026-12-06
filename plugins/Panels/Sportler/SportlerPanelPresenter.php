<?php

declare(strict_types=1);

namespace Runalyze\Plugins\Panels\Sportler;

use Runalyze\Bundle\CoreBundle\Component\Chart\ChartDefinition;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Plugin;
use Runalyze\Bundle\CoreBundle\Plugin\Panel\PanelConfigurationInterface;
use Runalyze\Bundle\CoreBundle\Plugin\Panel\PanelInterface;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;
use Symfony\Component\Clock\ClockInterface;

final readonly class SportlerPanelPresenter implements PanelInterface, PanelConfigurationInterface
{
    public function __construct(
        private SportlerPanelDataProvider $dataProvider,
        private ConfigurationManager $configurationManager,
        private ClockInterface $clock
    ) {}

    public function getKey(): string
    {
        return 'RunalyzePluginPanel_Sportler';
    }

    public function getName(): string
    {
        return __('Body values');
    }

    public function getDescription(): string
    {
        return __('Show body values: weight, resting heart rate and values like fat-, water- and muscles-percentage.');
    }

    public function getConfigurationTemplate(): string
    {
        return '@Sportler/configuration.html.twig';
    }

    /**
     * @return array<string, mixed>
     */
    public function getConfigurationData(Account $account, Plugin $installation): array
    {
        $data = $this->dataProvider->getConfigurationData($account, $installation);
        $data['weight_unit'] = $this->configurationManager->getList($account)->getUnitSystem()->getWeightUnit()->getAppendix();

        return $data;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function updateConfiguration(Account $account, Plugin $installation, array $data): void
    {
        $this->dataProvider->updateConfiguration($account, $installation, $data);
    }

    public function getTemplate(): string
    {
        return '@Sportler/panel.html.twig';
    }

    public function shouldReloadAfterTraining(): bool
    {
        return false;
    }

    /**
     * @return array<string, mixed>
     */
    public function present(Account $account, Plugin $installation): array
    {
        $data = $this->dataProvider->getData($account, $installation);
        $unit = $this->configurationManager->getList($account)->getUnitSystem()->getWeightUnit();

        $weights = [];
        $restingHeartRates = [];
        foreach ($data['weightHistory'] as $entry) {
            $timestamp = $entry['time'] * 1000;
            $weights[] = [$timestamp, $entry['weight'] > 0 ? (float) $unit->fromBaseUnit($entry['weight']) : null];
            $restingHeartRates[] = [$timestamp, $entry['pulseRest'] > 0 ? $entry['pulseRest'] : null];
        }

        $fat = [];
        $water = [];
        $muscles = [];
        foreach ($data['bodyCompositionHistory'] as $entry) {
            $timestamp = $entry['time'] * 1000;
            $fat[] = [$timestamp, $entry['fat'] > 0 ? $entry['fat'] : null];
            $water[] = [$timestamp, $entry['water'] > 0 ? $entry['water'] : null];
            $muscles[] = [$timestamp, $entry['muscles'] > 0 ? $entry['muscles'] : null];
        }

        $xAxis = [
            'type' => 'time',
            'max' => $this->clock->now()->getTimestamp() * 1000,
            'formatter' => [
                'kind' => 'month-year',
                'timeZone' => 'UTC',
            ],
        ];

        $weightSeries = [
            'name' => __('Weight'),
            'color' => '#008',
            'data' => $weights,
            'showPoints' => true,
        ];
        if ($data['configuration']['desiredWeight'] > 1) {
            $weightSeries['target'] = $data['configuration']['desiredWeight'];
        }

        $data['weight_chart'] = self::hasValues($weights, $restingHeartRates)
            ? new ChartDefinition('sportler_weights-' . $data['pluginId'], 320, 150, $xAxis, [
                [
                    'position' => 'left',
                    'minInterval' => 2,
                    'formatter' => [
                        'unit' => $unit->getAppendix(),
                        'decimals' => 1,
                    ],
                ],
                [
                    'position' => 'right',
                    'minInterval' => 1,
                    'alignTicks' => true,
                    'formatter' => [
                        'unit' => 'bpm',
                        'decimals' => 0,
                    ],
                ],
            ], [
                $weightSeries,
                [
                    'name' => __('Resting HR'),
                    'color' => '#800',
                    'axis' => 1,
                    'data' => $restingHeartRates,
                    'showPoints' => true,
                ],
            ])->templateData()
            : null;

        $percentageFormatter = [
            'unit' => '%',
            'decimals' => 0,
        ];
        $data['composition_chart'] = self::hasValues($fat, $water, $muscles)
            ? new ChartDefinition('sportler_analyse-' . $data['pluginId'], 320, 150, $xAxis, [
                [
                    'position' => 'left',
                    'minInterval' => 1,
                    'formatter' => $percentageFormatter,
                ],
                [
                    'position' => 'right',
                    'min' => 0,
                    'max' => 100,
                    'minInterval' => 1,
                    'formatter' => $percentageFormatter,
                ],
            ], [
                [
                    'name' => __('Fat'),
                    'color' => '#800',
                    'data' => $fat,
                    'showPoints' => true,
                ],
                [
                    'name' => __('Water'),
                    'color' => '#008',
                    'axis' => 1,
                    'data' => $water,
                    'showPoints' => true,
                ],
                [
                    'name' => __('Muscles'),
                    'color' => '#080',
                    'axis' => 1,
                    'data' => $muscles,
                    'showPoints' => true,
                ],
            ])->templateData()
            : null;

        return $data;
    }

    /**
     * @param list<array{int|float, int|float|null}> ...$series
     */
    private static function hasValues(array ...$series): bool
    {
        foreach ($series as $points) {
            foreach ($points as [, $value]) {
                if ($value !== null) {
                    return true;
                }
            }
        }

        return false;
    }
}

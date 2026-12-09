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
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class SportlerPanelPresenter implements PanelInterface, PanelConfigurationInterface
{
    public function __construct(
        private SportlerPanelDataProvider $dataProvider,
        private ConfigurationManager $configurationManager,
        private ClockInterface $clock,
        private TranslatorInterface $translator
    ) {}

    public function getKey(): string
    {
        return 'RunalyzePluginPanel_Sportler';
    }

    public function getName(): string
    {
        return $this->translator->trans('Body values');
    }

    public function getDescription(): string
    {
        return $this->translator->trans('Show body values: weight, resting heart rate and values like fat-, water- and muscles-percentage.');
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

        $now = $this->clock->now()->getTimestamp() * 1000;

        $weightSeries = [
            'name' => $this->translator->trans('Weight'),
            'color' => '#008',
            'data' => $weights,
            'showPoints' => true,
            'symbolSize' => 4,
        ];
        if ($data['configuration']['desiredWeight'] > 1) {
            $weightSeries['target'] = $data['configuration']['desiredWeight'];
        }

        $data['weight_chart'] = $this->hasValues($weights, $restingHeartRates)
            ? new ChartDefinition('sportler_weights-' . $data['pluginId'], 320, 150, $this->timeAxis($weights, $now), [
                [
                    'position' => 'left',
                    'minInterval' => 2,
                    ...$this->constantAxisBounds($weights, 2, $weightSeries['target'] ?? null),
                    'show' => $this->hasValues($weights),
                    'formatter' => [
                        'unit' => $unit->getAppendix(),
                        'decimals' => 1,
                        'trimTrailingZeros' => true,
                    ],
                ],
                [
                    'position' => 'right',
                    'minInterval' => 1,
                    'splitNumber' => 2,
                    ...$this->constantAxisBounds($restingHeartRates, 1),
                    'show' => $this->hasValues($restingHeartRates),
                    'formatter' => [
                        'unit' => 'bpm',
                        'decimals' => 0,
                    ],
                ],
            ], [
                $weightSeries,
                [
                    'name' => $this->translator->trans('Resting HR'),
                    'color' => '#800',
                    'axis' => 1,
                    'data' => $restingHeartRates,
                    'showPoints' => true,
                    'symbolSize' => 4,
                ],
            ])->templateData()
            : null;

        $percentageFormatter = [
            'unit' => '%',
            'decimals' => 0,
        ];
        $data['composition_chart'] = $this->hasValues($fat, $water, $muscles)
            ? new ChartDefinition('sportler_analyse-' . $data['pluginId'], 320, 150, $this->timeAxis($fat, $now), [
                [
                    'position' => 'left',
                    'minInterval' => 1,
                    ...$this->constantAxisBounds($fat, 1),
                    'show' => $this->hasValues($fat),
                    'formatter' => $percentageFormatter,
                ],
                [
                    'position' => 'right',
                    'min' => 0,
                    'max' => 100,
                    'minInterval' => 1,
                    'show' => $this->hasValues($water, $muscles),
                    'formatter' => $percentageFormatter,
                ],
            ], [
                [
                    'name' => $this->translator->trans('Fat'),
                    'color' => '#800',
                    'data' => $fat,
                    'showPoints' => true,
                    'symbolSize' => 4,
                ],
                [
                    'name' => $this->translator->trans('Water'),
                    'color' => '#008',
                    'axis' => 1,
                    'data' => $water,
                    'showPoints' => true,
                    'symbolSize' => 4,
                ],
                [
                    'name' => $this->translator->trans('Muscles'),
                    'color' => '#080',
                    'axis' => 1,
                    'data' => $muscles,
                    'showPoints' => true,
                    'symbolSize' => 4,
                ],
            ])->templateData()
            : null;

        return $data;
    }

    /**
     * @param list<array{int|float, int|float|null}> $points
     * @return array<string, mixed>
     */
    private function timeAxis(array $points, int $now): array
    {
        $day = 86400000;
        $shortRange = $points !== [] && $now - min(array_column($points, 0)) <= 90 * $day;

        return [
            'type' => 'time',
            'max' => $now,
            'minInterval' => ($shortRange ? 1 : 31) * $day,
            'splitNumber' => 4,
            'formatter' => [
                'kind' => $shortRange ? 'day-month' : 'month-year',
                'locale' => str_replace('_', '-', $this->translator->getLocale()),
                'timeZone' => 'UTC',
            ],
        ];
    }

    /**
     * @param list<array{int|float, int|float|null}> $points
     * @return array{min?: int, max?: int}
     */
    private function constantAxisBounds(array $points, int $step, int|float|null $target = null): array
    {
        $values = array_filter(array_column($points, 1), static fn (int|float|null $value): bool => $value !== null);
        if ($values === [] || min($values) !== max($values)) {
            return [];
        }

        $center = (int) round(min($values) / $step) * $step;
        $minimum = max(0, $center - $step);
        $maximum = $center + $step;
        if ($target !== null) {
            $minimum = min($minimum, (int) floor($target / $step) * $step);
            $maximum = max($maximum, (int) ceil($target / $step) * $step);
        }

        return [
            'min' => $minimum,
            'max' => $maximum,
        ];
    }

    /**
     * @param list<array{int|float, int|float|null}> ...$series
     */
    private function hasValues(array ...$series): bool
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

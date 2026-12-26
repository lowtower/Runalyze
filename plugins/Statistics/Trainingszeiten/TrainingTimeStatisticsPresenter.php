<?php

declare(strict_types=1);

namespace Runalyze\Plugins\Statistics\Trainingszeiten;

use DateTimeImmutable;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\Distance;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\Duration;
use Runalyze\Bundle\CoreBundle\Component\Chart\ChartDefinition;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\DistanceUnitSystem;
use Runalyze\Bundle\CoreBundle\Component\Date\CalendarNames;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Plugin;
use Runalyze\Bundle\CoreBundle\Plugin\Statistics\StatisticsConfigurationInterface;
use Runalyze\Bundle\CoreBundle\Plugin\Statistics\StatisticsFilterFactory;
use Runalyze\Bundle\CoreBundle\Plugin\Statistics\StatisticsInstallation;
use Runalyze\Bundle\CoreBundle\Plugin\Statistics\StatisticsInterface;
use Runalyze\Bundle\CoreBundle\Repository\TrainingRepository;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;
use Runalyze\Bundle\CoreBundle\Services\DoctrinePluginConfigurationStorage;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @phpstan-import-type NightActivity from TrainingTimeDistribution
 */
final readonly class TrainingTimeStatisticsPresenter implements StatisticsInterface, StatisticsConfigurationInterface
{
    public const string KEY = 'RunalyzePluginStat_Trainingszeiten';

    private const string SHOW_NIGHTS = 'show_extreme_times';

    public function __construct(
        private StatisticsFilterFactory $filterFactory,
        private TrainingRepository $trainingRepository,
        private TrainingTimeDistribution $distribution,
        private ConfigurationManager $configurationManager,
        private DoctrinePluginConfigurationStorage $configurationStorage,
        private TranslatorInterface $translator
    ) {}

    public function getKey(): string
    {
        return self::KEY;
    }

    public function getName(): string
    {
        return $this->translator->trans('Training times');
    }

    public function getDescription(?Account $account = null): string
    {
        return $this->translator->trans('Plot all your activity times by daytime/weekday and list your nightly activities.');
    }

    public function getTemplate(): string
    {
        return '@Trainingszeiten/statistics.html.twig';
    }

    public function getConfigurationTemplate(): string
    {
        return '@Trainingszeiten/configuration.html.twig';
    }

    public function getConfigurationData(Account $account, Plugin $installation): array
    {
        return [
            'showNights' => $this->showNights($account, $installation),
            'label' => $this->translator->trans('Show nightly activities'),
        ];
    }

    public function updateConfiguration(Account $account, Plugin $installation, array $data): void
    {
        StatisticsInstallation::requireId($account, $installation, self::KEY);
        $this->configurationStorage->saveValue($installation, self::SHOW_NIGHTS, isset($data[self::SHOW_NIGHTS]) ? '1' : '0');
    }

    public function present(Account $account, Plugin $installation, InputBag $query): array
    {
        $showNights = $this->showNights($account, $installation);
        $filter = $this->filterFactory->fromQuery($account, $query);
        $filter['years'][-1] = $this->translator->trans('Total');
        $sport = $filter['sport'] > 0 ? $filter['sport'] : null;
        $sports = $filter['sports'];
        unset($sports[-1]);
        if ($sport !== null) {
            $sports = [
                $sport => $sports[$sport],
            ];
        }

        $yearLabel = $filter['years'][$filter['year']] ?? (string) $filter['year'];
        $data = $this->distribution->summarize(
            $sports,
            $this->trainingRepository->findTrainingTimesFor($account, $sport, $filter['from'], $filter['until']),
            $showNights,
            $sport !== null
        );
        $configuration = $this->configurationManager->getList($account);
        $units = $configuration->getGeneral()->getDistanceUnitSystem();
        $mondayStart = (int) $configuration->get('general.WEEK_START') === 1;
        $decimals = (int) $configuration->get('activity-view.TRAINING_DECIMALS');
        $ticks = [];
        for ($day = 1; $day <= 7; ++$day) {
            $ticks[] = CalendarNames::shortWeekday($this->translator, $day);
        }

        return [
            'pluginId' => $installation->getId(),
            'filter' => $filter,
            'yearLabel' => $yearLabel,
            'title' => $this->getName() . ': ' . ($sport === null ? '' : $sports[$sport] . ', ') . $yearLabel,
            'daytime' => $this->plot('daytime', $data['daytime'], $sports, range(0, 23)),
            'weekday' => $this->plot('weekday', $data['weekday'], $sports, $ticks),
            'nightTitle' => $this->translator->trans('Nightly activities'),
            'nightDescription' => $this->translator->trans('2 a.m. is considered as <em>most extreme</em> time for a training. ')
                . $this->translator->trans('The 20 trainings being nearest to that time are listed.'),
            'nights' => array_map(
                fn (array $row): array => $this->nightRow($row, $sports[$row['sportId']], $units, $decimals, $mondayStart),
                $data['nights']
            ),
        ];
    }

    /**
     * @param array<int, non-empty-array<int, float>> $series
     * @param array<int, string> $sports
     * @param list<int|string> $labels
     * @return array{id: string, width: int, height: int, specification: string}|null
     */
    private function plot(string $id, array $series, array $sports, array $labels): ?array
    {
        $chartSeries = [];
        $maximum = 0.0;
        foreach ($series as $sportId => $hours) {
            $points = [];
            foreach ($hours as $hour => $value) {
                $points[] = [$hour, $value];
            }

            $chartSeries[] = [
                'name' => $sports[$sportId],
                'type' => 'bar',
                'stack' => 'training-hours',
                'data' => $points,
            ];
            $maximum += max($hours);
        }

        if ($maximum === 0.0) {
            return null;
        }

        return new ChartDefinition($id, 350, 190, [
            'type' => 'category',
            'categories' => array_map(strval(...), $labels),
        ], [[
            'min' => 0,
            'max' => $maximum,
            'minInterval' => 1,
            'formatter' => [
                'unit' => 'h',
            ],
        ]], $chartSeries)->templateData();
    }

    /**
     * @param NightActivity $row
     * @return array<string, mixed>
     */
    private function nightRow(array $row, string $sportName, DistanceUnitSystem $units, int $decimals, bool $mondayStart): array
    {
        $date = new DateTimeImmutable('@' . $row['time']);
        $daysSinceWeekStart = ((int) $date->format('w') + ($mondayStart ? 6 : 0)) % 7;
        $weekStart = $date->setTime(0, 0)->modify('-' . $daysSinceWeekStart . ' days');
        $distance = new Distance($this->translator, $row['distance'], $units);
        $value = match (true) {
            $row['distance'] <= 0 => Duration::format($row['duration']),
            $row['isTrack'] => $distance->stringMeter(),
            default => $distance->string(true, $decimals),
        };

        return [
            'id' => $row['id'],
            'time' => $date->format('H:i'),
            'date' => $date->format('d.m.Y'),
            'sportName' => $sportName,
            'sportIcon' => $row['sportIcon'],
            'duration' => $row['duration'],
            'value' => $value,
            'weekStart' => $weekStart->getTimestamp(),
            'weekEnd' => $weekStart->modify('+6 days')->setTime(23, 59, 59)->getTimestamp(),
        ];
    }

    private function showNights(Account $account, Plugin $installation): bool
    {
        $id = StatisticsInstallation::requireId($account, $installation, self::KEY);
        $configuration = $this->configurationStorage->loadForPlugins([$id]);

        return ($configuration[$id][self::SHOW_NIGHTS] ?? '1') === '1';
    }
}

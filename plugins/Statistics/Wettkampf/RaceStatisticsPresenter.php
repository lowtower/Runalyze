<?php

declare(strict_types=1);

namespace Runalyze\Plugins\Statistics\Wettkampf;

use Runalyze\AgeGrade\Lookup;
use Runalyze\Bundle\CoreBundle\Component\Activity\DataBrowserLinker;
use Runalyze\Bundle\CoreBundle\Component\Activity\PaceFormatter;
use Runalyze\Bundle\CoreBundle\Component\Activity\RaceResultDataview;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\Distance;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\Duration;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\Temperature;
use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\WeatherCondition;
use Runalyze\Bundle\CoreBundle\Component\Chart\ChartDefinition;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\DistanceUnitSystem;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Plugin;
use Runalyze\Bundle\CoreBundle\Entity\Sport;
use Runalyze\Bundle\CoreBundle\Plugin\Statistics\StatisticsActionHandlerInterface;
use Runalyze\Bundle\CoreBundle\Plugin\Statistics\StatisticsConfigurationInterface;
use Runalyze\Bundle\CoreBundle\Plugin\Statistics\StatisticsFilterFactory;
use Runalyze\Bundle\CoreBundle\Plugin\Statistics\StatisticsInterface;
use Runalyze\Bundle\CoreBundle\Repository\RaceresultRepository;
use Runalyze\Bundle\CoreBundle\Repository\SportRepository;
use Runalyze\Bundle\CoreBundle\Services\Activity\AgeGradeLookup;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Markup;

/**
 * @phpstan-import-type RaceStatisticsRow from RaceresultRepository
 */
final readonly class RaceStatisticsPresenter implements StatisticsInterface, StatisticsConfigurationInterface, StatisticsActionHandlerInterface
{
    public const string KEY = 'RunalyzePluginStat_Wettkampf';

    public function __construct(
        private StatisticsFilterFactory $filters,
        private SportRepository $sports,
        private RaceresultRepository $races,
        private ConfigurationManager $configurationManager,
        private RaceStatisticsSettings $settings,
        private AgeGradeLookup $ageGradeLookup,
        private TranslatorInterface $translator
    ) {}

    public function getKey(): string
    {
        return self::KEY;
    }

    public function getName(): string
    {
        return $this->translator->trans('Race results');
    }

    public function getDescription(?Account $account = null): string
    {
        return $this->translator->trans('Personal bests and everything else related to your competitions.');
    }

    public function getTemplate(): string
    {
        return '@Wettkampf/statistics.html.twig';
    }

    public function getConfigurationTemplate(): string
    {
        return '@Wettkampf/configuration.html.twig';
    }

    public function getConfigurationData(Account $account, Plugin $installation): array
    {
        $settings = $this->settings->forInstallation($account, $installation);
        $units = $this->configurationManager->getList($account)->getGeneral()->getDistanceUnitSystem();
        $factor = $units->distanceToPreferredUnitFactor();

        return [
            'mainDistance' => (string) round($settings['mainDistance'] * $factor, 2),
            'distances' => implode(', ', array_map(static fn (float $km): string => (string) round($km * $factor, 2), $settings['distances'])),
            'unit' => $units->distanceUnit(),
        ];
    }

    public function updateConfiguration(Account $account, Plugin $installation, array $data): void
    {
        $factor = $this->configurationManager->getList($account)->getGeneral()->getDistanceUnitSystem()->distanceToKmFactor();
        $this->settings->update($account, $installation, $data, $factor);
    }

    public function handleAction(Account $account, Plugin $installation, InputBag $query): void
    {
        $selection = $query->all()['dat'] ?? null;
        if ($selection !== null && $selection !== '') {
            $this->settings->updateFunRace($account, $installation, $selection);
        }
    }

    public function present(Account $account, Plugin $installation, InputBag $query): array
    {
        $configuration = $this->configurationManager->getList($account);
        $general = $configuration->getGeneral();
        $units = $general->getDistanceUnitSystem();
        $settings = $this->settings->forInstallation($account, $installation);

        $sports = $this->sports->findAllFor($account);
        $requestedSport = filter_var($query->all()['sport'] ?? null, FILTER_VALIDATE_INT);
        $sport = array_find($sports, static fn (Sport $sport): bool => $sport->getId() === $requestedSport)
            ?? array_find($sports, static fn (Sport $sport): bool => $sport->getId() === $general->getMainSport());
        $sportId = $sport?->getId();
        $races = $sportId === null ? [] : $this->races->findForStatistics($account, $sportId);
        $isRunning = $sportId === $general->getRunningSport();
        $currentYear = (int) $this->filters->todayFor($account)->format('Y');
        $ageGrade = $isRunning ? $this->ageGradeLookup->getLookup($account, $currentYear) : null;
        $paceFormatter = PaceFormatter::forSport($sport);

        $funIds = array_fill_keys($settings['funIds'], true);
        $rows = [];
        $groups = [];
        foreach ($races as $race) {
            $id = $race['id'];
            $rows[$id] = $this->raceRow($race, $configuration, $paceFormatter, $ageGrade, $currentYear, isset($funIds[$id]));
            $groups[(string) ($race['officialDistance'] ?? 0)][] = $race;
        }

        ksort($groups, SORT_NUMERIC);

        $bests = [];
        $plots = [];
        foreach ($groups as $distance => $group) {
            $distance = (float) $distance;
            if (count($group) < 2 && ! in_array($distance, $settings['distances'], true)) {
                continue;
            }

            $best = $group[0];
            foreach ($group as $race) {
                if ($race['officialTime'] < $best['officialTime']) {
                    $best = $race;
                }
            }

            $bests[] = $rows[$best['id']];
            $plots[] = $this->trend($distance, $group, $funIds, $units);
        }

        $activePlot = in_array($settings['mainDistance'], array_column($plots, 'km'), true)
            ? $settings['mainDistance']
            : ($plots[0]['km'] ?? null);
        $weather = [];
        foreach ($this->races->countWeatherConditionsForStatistics($account) as $condition => $count) {
            $weather[] = [
                'count' => $count,
                'icon' => new Markup(WeatherCondition::fromId($condition)->icon(), 'UTF-8'),
            ];
        }

        return [
            'pluginId' => $installation->getId(),
            'sport' => $sport,
            'sports' => $sports,
            'races' => $rows,
            'bests' => $bests,
            'comparison' => RaceYearComparison::table($this->translator, $races, $settings['distances'], $units),
            'plots' => $plots,
            'activePlot' => $activePlot,
            'isRunning' => $isRunning,
            'hasAgeGrade' => $ageGrade instanceof Lookup,
            'weather' => $weather,
        ];
    }

    /**
     * @param RaceStatisticsRow $race
     * @return array<string, mixed>
     */
    private function raceRow(
        array $race,
        RunalyzeConfigurationList $configuration,
        PaceFormatter $paceFormatter,
        ?Lookup $ageGrade,
        int $currentYear,
        bool $fun
    ): array {
        $general = $configuration->getGeneral();
        $distance = new Distance($this->translator, $race['officialDistance'], $general->getDistanceUnitSystem());
        $duration = new Duration($race['officialTime']);
        $pace = PaceFormatter::secondsPerKilometer($race['officialTime'], $race['officialDistance'] ?? 0.0);
        $condition = WeatherCondition::fromId($race['weatherid']);
        $temperature = new Temperature($this->translator, $race['temperature'], $general->getTemperatureUnit());

        $grade = null;
        if ($ageGrade instanceof Lookup && $race['officialDistance'] !== null && $race['officialDistance'] >= $ageGrade->getMinimalDistance() && $race['officialTime'] >= 1) {
            $grade = $ageGrade->getAgeGrade($race['officialDistance'], (int) $race['officialTime'], $currentYear - (int) gmdate('Y', $race['time']));
        }

        $ageStandard = $grade?->getAgeStandard();
        $openStandard = $grade?->getOpenStandard();

        return [
            'id' => $race['id'],
            'name' => $race['name'],
            'date' => gmdate('d.m.Y', $race['time']),
            'weekLink' => new DataBrowserLinker(weekStart: $general->getWeekStart())->week($race['time']),
            'distance' => $race['officialDistance'] > 0
                ? ($race['isTrack'] ? $distance->stringMeter() : $distance->string(true, (int) $configuration->get('activity-view.TRAINING_DECIMALS')))
                : '',
            'time' => $duration->competitionString(),
            'pace' => $paceFormatter->format($pace),
            'heartRate' => ($race['pulseAvg'] ?: '?') . ' / ' . ($race['pulseMax'] ?: '?') . ' bpm',
            'weather' => $condition === WeatherCondition::Unknown && $temperature->isEmpty()
                ? null
                : [
                    'icon' => new Markup($condition->icon($race['isNight'] === true), 'UTF-8'),
                    'text' => $condition->trans($this->translator) . ' ' . $this->translator->trans('at') . ' ' . $temperature->string(),
                ],
            'overall' => RaceResultDataview::placement($this->translator, $race['placeTotal'], $race['participantsTotal'], $this->translator->trans('of %u overall')),
            'ageGroup' => RaceResultDataview::placement($this->translator, $race['placeAgeclass'], $race['participantsAgeclass'], $this->translator->trans('of %u in your age group')),
            'gender' => RaceResultDataview::placement($this->translator, $race['placeGender'], $race['participantsGender'], $this->translator->trans('of %u men/women')),
            'fun' => $fun,
            'grade' => $grade === null ? '-' : number_format(100 * $grade->getPerformance(), 2) . ' %',
            'gradeTooltip' => $ageStandard === null || $openStandard === null ? '' : $this->translator->trans('Age standard') . ': ' . Duration::format($ageStandard) . ', '
                . $this->translator->trans('Open standard') . ': ' . Duration::format($openStandard) . ' '
                . sprintf($this->translator->trans('via tables by %s'), 'Alan Jones / WMA / USATF'),
        ];
    }

    /**
     * @param list<RaceStatisticsRow> $races
     * @param array<int, true> $funIds
     * @return array{km: float, name: string, id: string, chart: array{id: string, width: int, height: int, specification: string}}
     */
    private function trend(float $distance, array $races, array $funIds, DistanceUnitSystem $units): array
    {
        $results = [];
        foreach ($races as $race) {
            if (! isset($funIds[$race['id']])) {
                $results[$race['time'] * 1000] = $race['officialTime'] * 1000;
            }
        }

        $name = new Distance($this->translator, $distance, $units)->stringAuto(true, 1);
        $id = 'bestzeit' . (int) round($distance * 1000);
        ksort($results, SORT_NUMERIC);
        $points = [];
        foreach ($results as $timestamp => $duration) {
            $points[] = [$timestamp, $duration];
        }

        return [
            'km' => $distance,
            'name' => $name,
            'id' => $id,
            'chart' => new ChartDefinition($id, 480, 190, [
                'type' => 'time',
                'formatter' => [
                    'kind' => 'date',
                    'timeZone' => 'UTC',
                ],
            ], [[
                'formatter' => [
                    'kind' => 'duration',
                ],
            ]], [[
                'name' => str_replace("\u{A0}", ' ', sprintf($this->translator->trans('Result over %s'), $name)),
                'data' => $points,
                'showPoints' => true,
            ]])->templateData(),
        ];
    }
}

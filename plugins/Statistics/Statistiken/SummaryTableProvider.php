<?php

declare(strict_types=1);

namespace Runalyze\Plugins\Statistics\Statistiken;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use LogicException;
use Runalyze\Bundle\CoreBundle\Component\Dataset\AbstractDatasetColumn;
use Runalyze\Bundle\CoreBundle\Component\Dataset\Column\Distance;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetConfiguration;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DbalDatasetMetadata;
use Runalyze\Bundle\CoreBundle\Component\Date\CalendarNames;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Sport;
use Runalyze\Bundle\CoreBundle\Plugin\Statistics\StatisticsFilterFactory;
use Runalyze\Bundle\CoreBundle\Repository\DatasetRepository;
use Runalyze\Bundle\CoreBundle\Repository\SportRepository;
use Runalyze\Bundle\CoreBundle\Repository\TrainingRepository;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;
use Runalyze\Model\Sport\Entity as DatasetSport;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class SummaryTableProvider
{
    public function __construct(
        private DatasetSummaryRepository $summaries,
        private DatasetRepository $datasetRepository,
        private Connection $connection,
        private SportRepository $sportRepository,
        private TrainingRepository $trainingRepository,
        private StatisticsFilterFactory $filters,
        private ConfigurationManager $configurationManager,
        private TranslatorInterface $translator,
        #[Autowire(param: 'app.database_prefix')]
        private string $databasePrefix
    ) {}

    /**
     * @return array<string, mixed>
     * @throws LogicException if the account is not persisted
     */
    public function years(Account $account, ?int $sportId, bool $compare = false, bool $public = false): array
    {
        if ($account->getId() === null) {
            throw new LogicException('Summary statistics require a persisted account.');
        }

        $today = $this->filters->todayFor($account);
        $currentYear = (int) $today->format('Y');
        $onlyPublic = $public && ! $this->configurationManager->getList($account)->getPrivacy()->isListShowingAllActivities();
        $firstActivity = $this->trainingRepository->getStartTime($account, $onlyPublic);
        $firstYear = $firstActivity === null ? $currentYear : min($currentYear, (int) gmdate('Y', $firstActivity));

        return $this->table(
            $account,
            $sportId,
            $today->setDate($firstYear, 1, 1),
            $today->setDate($currentYear + 1, 1, 1),
            'year',
            $this->translator->trans('All years'),
            $compare,
            $public,
            $firstActivity
        );
    }

    /**
     * @return array<string, mixed>
     * @throws LogicException if the account is not persisted
     */
    public function table(
        Account $account,
        ?int $sportId,
        DateTimeImmutable $from,
        DateTimeImmutable $until,
        string $period,
        string $title,
        bool $compare,
        bool $public = false,
        ?int $firstActivity = null
    ): array {
        $accountId = $account->getId();
        if ($accountId === null) {
            throw new LogicException('Summary statistics require a persisted account.');
        }

        $sport = $sportId === null ? null : $this->sportRepository->findOneBy([
            'id' => $sportId,
            'account' => $account,
        ]);
        $missingSport = $sportId !== null && $sport === null;
        $sportId = $sport?->getId();
        $configuration = $this->configurationManager->getList($account);
        $runningAverages = $period === 'year' && $sportId === $configuration->getGeneral()->getRunningSport();
        $columns = $this->columns($account, $public);

        $dates = [];
        for ($date = $from; $date < $until; $date = $date->modify('+1 ' . $period)) {
            $dates[] = $date;
        }

        $starts = array_map(static fn (DateTimeImmutable $date): int => $date->getTimestamp(), $dates);
        $data = $starts === [] || $missingSport ? [] : $this->summaries->summarize(
            $account,
            $sportId,
            $starts,
            $until->getTimestamp(),
            array_column($columns, 'key'),
            $configuration->getVO2max()->useCorrectionForElevation(),
            $public && ! $configuration->getPrivacy()->isListShowingAllActivities()
        );

        $datasetSport = $sport instanceof Sport ? new DatasetSport([
            'id' => $sportId,
            DatasetSport::NAME => $sport->getName(),
            DatasetSport::HAS_DISTANCES => $sport->getDistances(),
            DatasetSport::PACE_UNIT => $sport->getSpeed(),
            DatasetSport::INTERNAL_SPORT_ID => $sport->getInternalSportId(),
        ]) : null;
        $metadata = new DbalDatasetMetadata($this->connection, $accountId, $this->databasePrefix);
        $today = $runningAverages ? $this->filters->todayFor($account) : null;
        $sundayStart = (int) $configuration->get('general.WEEK_START') !== 1;
        $rows = [];
        foreach (array_reverse($dates, true) as $index => $date) {
            $start = $starts[$index];
            $end = ($starts[$index + 1] ?? $until->getTimestamp()) - 1;
            $row = $data[$start] ?? [];
            $cells = [];
            $averages = null;
            if ($row !== []) {
                if ($compare) {
                    $row[Distance::KEY_DISTANCE_COMPARISON] = (float) ($data[$starts[$index - 1] ?? 0]['distance'] ?? 0.0);
                }

                $row['sportid'] = $sportId ?? 0;
                $context = new DatasetContext($row, $this->translator, $metadata, $datasetSport, isShared: $public, configuration: $configuration);
                foreach ($columns as ['key' => $key, 'style' => $style]) {
                    $extra = $key->valueDependendCssStyle($context);
                    $cells[] = [
                        'class' => trim($key->cssClass() . ' ' . ($extra['class'] ?? '')),
                        'style' => $style . ($extra['style'] ?? ''),
                        'html' => $key->stringFor($context),
                    ];
                }

                if ($today instanceof DateTimeImmutable) {
                    $averages = $this->runningAverages($date, $today, $firstActivity, (float) $row['distance']);
                }
            }

            $rows[] = [
                'start' => $start,
                'end' => $end,
                'label' => match ($period) {
                    'year' => $date->format('Y'),
                    'month' => CalendarNames::month($this->translator, (int) $date->format('m')),
                    default => $this->translator->trans('Week') . ' ' . (int) ($sundayStart ? $date->modify('+1 day') : $date)->format('W'),
                },
                'range' => $period === 'week' ? $date->format('d.m') . ' - ' . gmdate('d.m', $end) : '',
                'count' => (int) ($row['num'] ?? 0),
                'averages' => $averages,
                'cells' => $cells,
            ];
        }

        return [
            'title' => $title,
            'period' => $period,
            'sport' => $sportId,
            'publicUsername' => $public ? $account->getUsername() : null,
            'distanceUnit' => $configuration->getUnitSystem()->getDistanceUnit(),
            'hasRunningAverages' => $runningAverages,
            'colspan' => count($columns) + 2 + (int) $runningAverages,
            'rows' => $rows,
        ];
    }

    /**
     * @return list<array{key: AbstractDatasetColumn, style: string}>
     */
    private function columns(Account $account, bool $public): array
    {
        $definitions = [];
        foreach ($this->datasetRepository->findAllFor($account) as $entry) {
            $definitions[] = [
                'keyid' => $entry->getKeyId(),
                'active' => $entry->getActive(),
                'style' => $entry->getStyle(),
                'privacy' => $entry->getPrivacy(),
            ];
        }

        $configuration = DatasetConfiguration::fromRows($definitions, $this->translator, isShared: $public);
        $columns = [];
        foreach ($configuration->activeKeys() as $datasetKey) {
            $key = $datasetKey->column($this->translator);
            if ($key->summaryMode() !== null) {
                $columns[] = [
                    'key' => $key,
                    'style' => $configuration->getStyle($datasetKey),
                ];
            }
        }

        return $columns;
    }

    /**
     * @return array{weekly: float, monthly: float}
     */
    private function runningAverages(DateTimeImmutable $year, DateTimeImmutable $today, ?int $firstActivity, float $distance): array
    {
        $first = $year;
        $end = $year->modify('+1 year');
        $monthFactor = 12.0;
        if ($year->format('Y') === $today->format('Y')) {
            $end = $today->modify('+1 day');
            $monthFactor = ($end->getTimestamp() - $first->getTimestamp()) / 86400 / 30.4;
        } elseif ($firstActivity !== null && gmdate('Y', $firstActivity) === $year->format('Y')) {
            $first = new DateTimeImmutable('@' . $firstActivity)->setTime(0, 0);
            $monthFactor = ($end->getTimestamp() - $first->getTimestamp()) / 86400 / 30.4;
        }

        $days = ($end->getTimestamp() - $first->getTimestamp()) / 86400;

        return [
            'weekly' => $distance * 7 / $days,
            'monthly' => $distance / $monthFactor,
        ];
    }
}

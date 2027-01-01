<?php

declare(strict_types=1);

namespace Runalyze\Plugins\Statistics\MonthlyStats;

use App\Entity\Account;
use App\Entity\Plugin;
use App\Plugin\Statistics\StatisticsFilterFactory;
use App\Plugin\Statistics\StatisticsInterface;
use App\Repository\TrainingRepository;
use App\Services\Configuration\ConfigurationManager;
use App\Services\Selection\SportSelectionFactory;
use App\Twig\ValueExtension;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class MonthlyStatisticsPresenter implements StatisticsInterface
{
    public const string KEY = 'RunalyzePluginStat_MonthlyStats';

    public function __construct(
        private SportSelectionFactory $sportSelectionFactory,
        private TrainingRepository $trainingRepository,
        private ConfigurationManager $configurationManager,
        private TranslatorInterface $translator
    ) {}

    public function getKey(): string
    {
        return self::KEY;
    }

    public function getName(): string
    {
        return $this->translator->trans('Monthly Stats');
    }

    public function getIcon(): string
    {
        return 'calendar-days';
    }

    public function getDescription(?Account $account = null): string
    {
        $unit = $this->configurationManager->getList($account)->getGeneral()->getDistanceUnitSystem()->distanceUnit();

        return sprintf($this->translator->trans('How many %s/hours did you do per month'), $unit);
    }

    public function getTemplate(): string
    {
        return '@MonthlyStats/statistics.html.twig';
    }

    /**
     * @return array{pluginId: ?int, monthlyData: MonthlyStatisticsData}
     */
    public function present(Account $account, Plugin $installation, InputBag $query): array
    {
        $sport = $query->getString('sport');
        $sportSelection = $this->sportSelectionFactory->getSelection(
            $sport === (string) StatisticsFilterFactory::ALL ? SportSelectionFactory::ALL : $sport,
            account: $account
        );
        $metricSelection = new MonthlyStatisticsMetricSelection($this->translator, $query->get('dat'));

        if (! $metricSelection->hasCurrentKey()) {
            $metricSelection->setCurrentKey(MonthlyStatisticsMetricSelection::DISTANCE);
        }

        $monthlyData = new MonthlyStatisticsData($sportSelection, $metricSelection, $this->trainingRepository, $account);
        $monthlyData->setValueExtension(new ValueExtension($this->configurationManager, $account));

        return [
            'pluginId' => $installation->getId(),
            'monthlyData' => $monthlyData,
        ];
    }
}

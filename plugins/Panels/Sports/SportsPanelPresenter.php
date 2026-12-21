<?php

declare(strict_types=1);

namespace Runalyze\Plugins\Panels\Sports;

use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Plugin;
use Runalyze\Bundle\CoreBundle\Model\Sport\SportStatistics;
use Runalyze\Bundle\CoreBundle\Plugin\Panel\PanelInterface;
use Runalyze\Bundle\CoreBundle\Repository\SportRepository;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;
use Runalyze\Util\LocalTime;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class SportsPanelPresenter implements PanelInterface
{
    public function __construct(
        private SportRepository $sportRepository,
        private ConfigurationManager $configurationManager,
        private ClockInterface $clock,
        private TranslatorInterface $translator
    ) {}

    public function getKey(): string
    {
        return 'RunalyzePluginPanel_Sports';
    }

    public function getName(): string
    {
        return $this->translator->trans('Sports');
    }

    public function getDescription(): string
    {
        return $this->translator->trans('Summary of your activities for each sport.');
    }

    public function getTemplate(): string
    {
        return '@Sports/panel.html.twig';
    }

    public function shouldReloadAfterTraining(): bool
    {
        return true;
    }

    /**
     * @return array{
     *     week_statistics: SportStatistics,
     *     month_statistics: SportStatistics,
     *     year_statistics: SportStatistics,
     *     total_statistics: SportStatistics
     * }
     */
    public function present(Account $account, Plugin $installation): array
    {
        $today = new LocalTime($this->clock->now()->getTimestamp());
        $today->setTime(0, 0, 0);

        $weekStartDay = (int) $this->configurationManager->getList($account)->get('general.WEEK_START');
        $daysSinceWeekStart = ((int) $today->format('w') - $weekStartDay + 7) % 7;
        $weekStart = clone $today;
        $weekStart->modify(sprintf('-%d days', $daysSinceWeekStart));
        $monthStart = clone $today;
        $monthStart->modify('first day of this month');
        $yearStart = clone $today;
        $yearStart->modify('first day of January this year');

        /** @var SportStatistics $weekStatistics */
        $weekStatistics = $this->sportRepository->getSportStatisticsSince($weekStart->getTimestamp(), $account);
        /** @var SportStatistics $monthStatistics */
        $monthStatistics = $this->sportRepository->getSportStatisticsSince($monthStart->getTimestamp(), $account);
        /** @var SportStatistics $yearStatistics */
        $yearStatistics = $this->sportRepository->getSportStatisticsSince($yearStart->getTimestamp(), $account);
        /** @var SportStatistics $totalStatistics */
        $totalStatistics = $this->sportRepository->getSportStatisticsSince(null, $account);

        return [
            'week_statistics' => $weekStatistics,
            'month_statistics' => $monthStatistics,
            'year_statistics' => $yearStatistics,
            'total_statistics' => $totalStatistics,
        ];
    }
}

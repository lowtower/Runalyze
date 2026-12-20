<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Controller\Internal;

use Runalyze\Bundle\CoreBundle\Component\Account\AccountLocalDate;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Repository\SportRepository;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route(path: '/_internal/panel')]
class PanelController extends AbstractController
{
    public function __construct(
        private readonly SportRepository $sportRepository,
        private readonly ConfigurationManager $configuration,
        private readonly ClockInterface $clock
    ) {}

    /**
     * @throws AccessDeniedException
     */
    #[Route(path: '/sport', name: 'internal-sport-panel', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function sportStatAction(#[CurrentUser] Account $account): JsonResponse
    {
        $today = AccountLocalDate::fromInstant($account, $this->clock->now());
        $week = $this->configuration->getList($account)->getGeneral()->getWeekStart();
        $days = ((int) $today->format('N') - 1 - $week->differenceToMondayInDays()) % 7;
        $weekStart = $today->modify(sprintf('-%d days', $days))->getTimestamp();
        $monthStart = $today->modify('first day of this month')->getTimestamp();
        $yearStart = $today->setDate((int) $today->format('Y'), 1, 1)->getTimestamp();

        return new JsonResponse([
            'weekStatistics' => $this->sportRepository->getSportStatisticsSince($weekStart, $account, true),
            'monthStatistics' => $this->sportRepository->getSportStatisticsSince($monthStart, $account, true),
            'yearStatistics' => $this->sportRepository->getSportStatisticsSince($yearStart, $account, true),
            'totalStatistics' => $this->sportRepository->getSportStatisticsSince(null, $account, true),
        ]);
    }
}

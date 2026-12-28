<?php

declare(strict_types=1);

namespace App\Controller\Internal;

use App\Component\Account\AccountLocalDate;
use App\Entity\Account;
use App\Repository\SportRepository;
use App\Services\Configuration\ConfigurationManager;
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
            'weekStatistics' => $this->sportRepository->findSportTotalsSince($weekStart, $account),
            'monthStatistics' => $this->sportRepository->findSportTotalsSince($monthStart, $account),
            'yearStatistics' => $this->sportRepository->findSportTotalsSince($yearStart, $account),
            'totalStatistics' => $this->sportRepository->findSportTotalsSince(null, $account),
        ]);
    }
}

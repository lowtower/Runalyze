<?php

namespace Runalyze\Bundle\CoreBundle\Controller\Internal;

use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Repository\SportRepository;
use Runalyze\Util\LocalTime;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route(path: '/_internal/panel')]
class PanelController extends AbstractController
{
    public function __construct(
        private readonly SportRepository $sportRepository,
        private readonly TranslatorInterface $translator
    ) {}

    /**
     * @throws AccessDeniedException
     */
    #[Route(path: '/sport', name: 'internal-sport-panel', methods: ['GET'])]
    public function sportStatAction(?Account $account = null): JsonResponse
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        $today = new LocalTime(translator: $this->translator)->setTime(0, 0, 0);
        $weekStart = $today->weekstart();
        $monthStart = $today->monthStart();
        $yearStart = $today->yearStart();

        return new JsonResponse([
            'weekStatistics' => $this->sportRepository->getSportStatisticsSince($weekStart, $account, true),
            'monthStatistics' => $this->sportRepository->getSportStatisticsSince($monthStart, $account, true),
            'yearStatistics' => $this->sportRepository->getSportStatisticsSince($yearStart, $account, true),
            'totalStatistics' => $this->sportRepository->getSportStatisticsSince(null, $account, true),
        ]);
    }
}

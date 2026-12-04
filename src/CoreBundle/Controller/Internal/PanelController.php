<?php

namespace Runalyze\Bundle\CoreBundle\Controller\Internal;

use Doctrine\Persistence\ManagerRegistry;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Sport;
use Runalyze\Bundle\CoreBundle\Repository\SportRepository;
use Runalyze\Translation\TranslatorRegistry;
use Runalyze\Util\LocalTime;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route(path: '/_internal/panel')]
class PanelController extends AbstractController
{
    private readonly TranslatorInterface $translator;

    public function __construct(
        protected ManagerRegistry $doctrine,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
    }

    /**
     * @throws AccessDeniedException
     */
    #[Route(path: '/sport', name: 'internal-sport-panel', methods: ['GET'])]
    public function sportStatAction(?Account $account = null): JsonResponse
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        /** @var SportRepository $sportRepository */
        $sportRepository = $this->doctrine
            ->getRepository(Sport::class);

        $today = new LocalTime(translator: $this->translator)->setTime(0, 0, 0);
        $weekStart = $today->weekstart();
        $monthStart = $today->monthStart();
        $yearStart = $today->yearStart();

        return new JsonResponse([
            'weekStatistics' => $sportRepository->getSportStatisticsSince($weekStart, $account, true),
            'monthStatistics' => $sportRepository->getSportStatisticsSince($monthStart, $account, true),
            'yearStatistics' => $sportRepository->getSportStatisticsSince($yearStart, $account, true),
            'totalStatistics' => $sportRepository->getSportStatisticsSince(null, $account, true),
        ]);
    }
}

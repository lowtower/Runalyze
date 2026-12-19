<?php

namespace Runalyze\Bundle\CoreBundle\Controller\My;

use InvalidArgumentException;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Raceresult;
use Runalyze\Bundle\CoreBundle\Entity\Training;
use Runalyze\Bundle\CoreBundle\Form\RaceResultType;
use Runalyze\Bundle\CoreBundle\Repository\RaceresultRepository;
use Runalyze\Bundle\CoreBundle\Repository\SportRepository;
use Runalyze\Bundle\CoreBundle\Repository\TrainingRepository;
use Runalyze\Bundle\CoreBundle\Services\Activity\AgeGradeLookup;
use Runalyze\Bundle\CoreBundle\Services\LegacyCache;
use Runalyze\Metrics\Velocity\Unit\KilometerPerHour;
use Runalyze\Sports\Running\VO2max\Estimation\DanielsGilbertFormula;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

#[Route(path: '/my/raceresult')]
class RaceResultController extends AbstractController
{
    public function __construct(
        private readonly RaceresultRepository $raceresultRepository,
        private readonly SportRepository $sportRepository,
        private readonly TrainingRepository $trainingRepository,
        private readonly LegacyCache $legacyCache,
        private readonly AgeGradeLookup $ageGradeLookup,
        private readonly CsrfTokenManagerInterface $csrfTokenManager,
    ) {}

    /**
     * @throws AccessDeniedException if the activity does not belong to the account or does not exist
     */
    #[Route(path: '/{activityId}', name: 'raceresult-form', requirements: [
        'activityId' => '\d+',
    ], methods: ['GET', 'POST'])]
    public function raceresultFormAction(int $activityId, ?Account $account = null, ?Request $request = null): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        $activity = $this->trainingRepository
            ->findForAccount($activityId, $account->getId());

        if (! $activity instanceof Training) {
            throw $this->createAccessDeniedException();
        }

        $raceResult = $this->raceresultRepository
            ->findForAccount($activityId, $account->getId());
        $isNew = false;

        if (! $raceResult instanceof Raceresult) {
            $isNew = true;
            $raceResult = new Raceresult();
            $raceResult->setAccount($account);
            $raceResult->fillFromActivity($activity);
        }

        $form = $this->createForm(RaceResultType::class, $raceResult, [
            'action' => $this->generateUrl('raceresult-form', [
                'activityId' => $activityId,
            ]),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->raceresultRepository
                ->save($raceResult);
            $this->legacyCache
                ->clearRaceResultCache($raceResult);
        }

        try {
            $paceUnit = $activity->getSport()->getSpeedUnit();
        } catch (InvalidArgumentException) {
            $paceUnit = new KilometerPerHour();
        }

        return $this->render('my/raceresult/form.html.twig', [
            'form' => $form->createView(),
            'isNew' => $isNew,
            'activity' => $activity,
            'paceUnit' => $paceUnit,
        ]);
    }

    /**
     * @throws AccessDeniedException if the race result does not belong to the account or does not exist
     */
    #[Route(path: '/{activityId}/delete', name: 'raceresult-delete', requirements: [
        'activityId' => '\d+',
    ], methods: ['POST'])]
    /**
     * @throws AccessDeniedHttpException if the user is not authorized or the request does not contain a valid CSRF token
     */
    public function raceresultDeleteAction(Request $request, int $activityId, ?Account $account = null): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        if (!$this->csrfTokenManager->isTokenValid(new CsrfToken('raceresult-delete', $request->request->getString('_token')))) {
            throw new AccessDeniedHttpException();
        }

        $raceResult = $this->raceresultRepository
            ->findForAccount($activityId, $account->getId());

        if ($raceResult instanceof Raceresult) {
            $this->raceresultRepository
                ->delete($raceResult);
            $this->legacyCache
                ->clearRaceResultCache($raceResult);
        } else {
            throw $this->createAccessDeniedException();
        }

        return $this->render('my/raceresult/deleted.html.twig');
    }

    #[Route(path: '/performance-chart', name: 'race-results-performance-chart', methods: ['GET'])]
    public function performanceChartAction(?Account $account = null): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        $danielsGilbertFormula = new DanielsGilbertFormula();
        $ageGradeLookup = $this->ageGradeLookup
            ->getLookup() ?: $this->ageGradeLookup
            ->getDefaultLookup();
        $distances = [0.06, 0.1, 0.2, 0.4, 0.8, 1.0, 1.5, 3.0, 5.0, 10.0, 21.1, 42.2, 50.0];
        $distanceTicks = [0.06, 0.1, 0.2, 0.4, 0.8, 1.5, 3.0, 5.0, 10.0, 21.1, 42.2];
        $ageStandardTimes = array_map($ageGradeLookup->getAgeStandard(...), $distances);
        $ageStandardVO2max = array_map($danielsGilbertFormula->estimateFromRaceResult(...), $distances, $ageStandardTimes);

        return $this->render('my/raceresult/performance_chart.html.twig', [
            'runningSportId' => $this->sportRepository
                ->findRunningFor($account)
                ->getId(),
            'mainDistances' => $distances,
            'mainDistanceTicks' => $distanceTicks,
            'ageStandardTimes' => $ageStandardTimes,
            'ageStandardVO2max' => $ageStandardVO2max,
        ]);
    }
}

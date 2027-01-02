<?php

namespace App\Controller;

use App\Component\Account\AccountLocalDate;
use App\Component\Running\DanielsGilbertFormula;
use App\Entity\Account;
use App\Entity\Raceresult;
use App\Entity\Training;
use App\Form\RaceResultType;
use App\Repository\RaceresultRepository;
use App\Repository\SportRepository;
use App\Repository\TrainingRepository;
use App\Services\Activity\AgeGradeLookup;
use App\Services\Configuration\ConfigurationManager;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route(path: '/race-results')]
#[IsGranted('ROLE_USER')]
class RaceResultController extends AbstractController
{
    public function __construct(
        private readonly RaceresultRepository $raceresultRepository,
        private readonly SportRepository $sportRepository,
        private readonly TrainingRepository $trainingRepository,
        private readonly AgeGradeLookup $ageGradeLookup,
    ) {}

    /**
     * @throws AccessDeniedException if the activity does not belong to the account or does not exist
     */
    #[Route(path: '/{activityId}', name: 'raceresult-form', requirements: [
        'activityId' => '\d+',
    ], methods: ['GET', 'POST'])]
    public function raceresultFormAction(int $activityId, #[CurrentUser] Account $account, Request $request): Response
    {
        $activity = $this->trainingRepository
            ->findForAccount($activityId, $account->requireId());

        if (! $activity instanceof Training) {
            throw $this->createAccessDeniedException();
        }

        $raceResult = $this->raceresultRepository
            ->findForAccount($activityId, $account->requireId());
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
        }

        return $this->render('race-results/form.html.twig', [
            'form' => $form->createView(),
            'isNew' => $isNew,
            'activity' => $activity,
            'paceUnit' => $activity->getSport()->getSpeedUnit(),
        ]);
    }

    /**
     * @throws AccessDeniedException if the race result does not belong to the account or does not exist
     * @throws AccessDeniedHttpException if the user is not authorized or the request does not contain a valid CSRF token
     */
    #[Route(path: '/{activityId}/delete', name: 'raceresult-delete', requirements: [
        'activityId' => '\d+',
    ], methods: ['POST'])]
    public function raceresultDeleteAction(Request $request, int $activityId, #[CurrentUser] Account $account): Response
    {
        if (! $this->isCsrfTokenValid('raceresult-delete', $request->request->getString('_token'))) {
            throw new AccessDeniedHttpException();
        }

        $raceResult = $this->raceresultRepository
            ->findForAccount($activityId, $account->requireId());

        if ($raceResult instanceof Raceresult) {
            $this->raceresultRepository
                ->delete($raceResult);
        } else {
            throw $this->createAccessDeniedException();
        }

        return $this->render('race-results/deleted.html.twig');
    }

    #[Route(path: '/performance-chart', name: 'race-results-performance-chart', methods: ['GET'])]
    public function performanceChartAction(#[CurrentUser] Account $account, ClockInterface $clock, ConfigurationManager $configurationManager): Response
    {
        $danielsGilbertFormula = new DanielsGilbertFormula();
        $ageGradeLookup = $this->ageGradeLookup
            ->getLookup() ?: $this->ageGradeLookup
            ->getDefaultLookup();
        $distances = [0.06, 0.1, 0.2, 0.4, 0.8, 1.0, 1.5, 1.61, 3.0, 5.0, 10.0, 21.1, 42.2, 50.0];
        $distanceTicks = [0.06, 0.1, 0.2, 0.4, 0.8, 1.5, 3.0, 5.0, 10.0, 21.1, 42.2];
        $ageStandardTimes = array_map($ageGradeLookup->getAgeStandard(...), $distances);
        $ageStandardVO2max = array_map(
            static fn (float $km, ?float $seconds): ?float => $seconds === null ? null : $danielsGilbertFormula->estimateFromRaceResult($km, $seconds),
            $distances,
            $ageStandardTimes
        );
        $ageStandardDistances = [];
        foreach ($distances as $distance) {
            $source = $ageGradeLookup->getSourceLabel($distance);
            if ($source !== null) {
                $ageStandardDistances[$source][] = $distance;
            }
        }
        $startTime = $configurationManager->getList($account)->getData()->getStartTime();
        $startYear = (int) gmdate('Y', $startTime);
        $currentYear = (int) AccountLocalDate::fromInstant($account, $clock->now())->format('Y');
        $years = $startTime > 0 && $startYear <= $currentYear ? range($currentYear, $startYear) : [];


        return $this->render('race-results/performance_chart.html.twig', [
            'runningSportId' => $this->sportRepository
                ->findRunningFor($account, true)
                ?->getId(),
            'mainDistances' => $distances,
            'years' => $years,
            'mainDistanceTicks' => $distanceTicks,
            'ageStandardTimes' => $ageStandardTimes,
            'ageStandardDistances' => $ageStandardDistances,
            'ageStandardVO2max' => $ageStandardVO2max,
        ]);
    }
}

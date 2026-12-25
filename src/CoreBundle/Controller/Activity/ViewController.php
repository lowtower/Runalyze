<?php

namespace Runalyze\Bundle\CoreBundle\Controller\Activity;

use Runalyze\AgeGrade\Lookup;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationNotFoundException;
use Runalyze\Bundle\CoreBundle\Component\Activity\ElevationInfoPresenter;
use Runalyze\Bundle\CoreBundle\Component\Activity\LapWindow;
use Runalyze\Bundle\CoreBundle\Component\Activity\LapWindowOptions;
use Runalyze\Bundle\CoreBundle\Component\Activity\Tool\BestSubSegmentsStatistics;
use Runalyze\Bundle\CoreBundle\Component\Activity\Tool\TimeSeriesStatistics;
use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\TrainingView;
use Runalyze\Bundle\CoreBundle\Component\Activity\VO2maxCalculationDetailsDecorator;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\TerrainChartFactory;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Common\AccountRelatedEntityInterface;
use Runalyze\Bundle\CoreBundle\Entity\Route as RouteEntity;
use Runalyze\Bundle\CoreBundle\Entity\Trackdata;
use Runalyze\Bundle\CoreBundle\Entity\Training;
use Runalyze\Bundle\CoreBundle\Repository\TrackdataRepository;
use Runalyze\Bundle\CoreBundle\Repository\TrainingRepository;
use Runalyze\Bundle\CoreBundle\Services\Activity\ActivityContextFactory;
use Runalyze\Bundle\CoreBundle\Services\Activity\ActivityPresentationContextFactory;
use Runalyze\Bundle\CoreBundle\Services\Activity\ActivityShareMenu;
use Runalyze\Bundle\CoreBundle\Services\Activity\AgeGradeLookup;
use Runalyze\Bundle\CoreBundle\Services\Activity\SharedActivityUrlGenerator;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;
use Runalyze\Bundle\CoreBundle\Services\LegacyCache;
use Runalyze\Bundle\CoreBundle\Services\LegacyContentResponseFactory;
use Runalyze\Metrics\Velocity\Unit\PaceEnum;
use Runalyze\Model\Trackdata\Entity as TrackdataModel;
use Runalyze\Service\ElevationCorrection\StepwiseElevationProfileFixer;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;
use Throwable;

class ViewController extends AbstractController
{
    public function __construct(
        private readonly TrainingRepository $trainingRepository,
        private readonly TrackdataRepository $trackdataRepository,
        private readonly ActivityContextFactory $activityContextFactory,
        private readonly ActivityPresentationContextFactory $activityPresentationContextFactory,
        private readonly ConfigurationManager $configurationManager,
        private readonly LegacyCache $legacyCache,
        private readonly LegacyContentResponseFactory $legacyContentResponseFactory,
        private readonly TranslatorInterface $translator
    ) {}

    /**
     * @throws NotFoundHttpException
     */
    private function getPresentationContext(int $id, Account $account, bool $isShared = false, ?Lookup $ageGradeLookup = null, ?int $ageGradeReferenceYear = null): ActivityPresentationContext
    {
        try {
            return $this->activityPresentationContextFactory->create($id, $account, $isShared, ageGradeLookup: $ageGradeLookup, ageGradeReferenceYear: $ageGradeReferenceYear);
        } catch (ActivityPresentationNotFoundException $activityPresentationNotFoundException) {
            throw $this->createNotFoundException('Activity not found.', $activityPresentationNotFoundException);
        }
    }

    protected function getTraining(int $id): ?Training
    {
        return $this->trainingRepository
            ->find($id);
    }

    /**
     * @throws NotFoundHttpException
     */
    protected function checkThatEntityBelongsToActivity(AccountRelatedEntityInterface $entity, Account $account): void
    {
        if ($entity->getAccount()?->getId() !== $account->getId()) {
            throw $this->createNotFoundException();
        }
    }

    /**
     * @throws NotFoundHttpException
     * @throws BadRequestHttpException if an obsolete write action is requested
     * @throws Throwable if the legacy training view throws
     */
    #[Route(path: '/activity/{id}', name: 'ActivityShow', requirements: [
        'id' => '\d+',
    ], methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function displayAction(Request $request, int $id, ActivityShareMenu $shareMenu, SharedActivityUrlGenerator $sharedActivityUrls, AgeGradeLookup $ageGradeLookup, #[CurrentUser] Account $account): Response
    {
        if (in_array($request->query->get('action'), ['changePrivacy', 'delete'], true)) {
            throw new BadRequestHttpException('Use the dedicated activity write endpoint.');
        }

        $activity = $this->getTraining($id);

        if (! $activity instanceof Training) {
            throw $this->createNotFoundException('Activity not found.');
        }

        $isOwnActivity = $activity->getAccount()
            ->getId() == $account->getId();

        if (! $isOwnActivity && ! $activity->isPublic()) {
            throw $this->createNotFoundException('Activity not found.');
        }

        if (! $request->query->get('silent')) {
            $owner = $activity->getAccount();
            $referenceYear = (int) $activity->getDateTime()->format('Y');
            $context = $this->getPresentationContext($activity->requireId(), $owner, ! $isOwnActivity, $ageGradeLookup->getLookup($owner, $referenceYear), $referenceYear);
            $repository = $this->trainingRepository;
            $view = new TrainingView(
                $context,
                $this->translator,
                $isOwnActivity ? $shareMenu->links($context, $request) : [],
                $repository->getIdOfPreviousActivityForAccount($account, $id, $activity->getTime()),
                $repository->getIdOfNextActivityForAccount($account, $id, $activity->getTime())
            );

            return $this->legacyContentResponseFactory->create(
                $this->renderView('activity/training_view.html.twig', [
                    ...$view->templateData(),
                    'activityUrl' => $sharedActivityUrls->generate($activity->requireId()),
                    'username' => $owner->getUsername(),
                ]),
                $request
            );
        }

        return new Response();
    }

    /**
     * @throws AccessDeniedException if the CSRF token is invalid
     * @throws NotFoundHttpException if the activity does not exist or does not belong to the account
     */
    #[Route(path: '/activity/{id}/privacy', name: 'activity-privacy', requirements: [
        'id' => '\d+',
    ], methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function changePrivacyAction(Request $request, int $id, #[CurrentUser] Account $account): Response
    {
        if (! $this->isCsrfTokenValid('activity-privacy', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        $activity = $this->getTraining($id);
        if (! $activity instanceof Training) {
            throw $this->createNotFoundException('Activity not found.');
        }

        $this->checkThatEntityBelongsToActivity($activity, $account);
        $this->trainingRepository
            ->save($activity->togglePrivacy());
        $this->legacyCache
            ->clearActivityCache($activity);

        return new Response();
    }

    /**
     * @throws NotFoundHttpException
     */
    #[Route(path: '/activity/{id}/vo2max-info', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function vo2maxInfoAction(int $id, #[CurrentUser] Account $account): Response
    {
        $activity = $this->getTraining($id);

        if (! $activity instanceof Training) {
            throw $this->createNotFoundException('Activity not found.');
        }

        $this->checkThatEntityBelongsToActivity($activity, $account);

        if ((float) $activity->getVO2max() <= 0.0 || (int) $activity->getPulseAvg() <= 0) {
            return $this->render('activity/tool/not_possible.html.twig');
        }

        $configList = $this->configurationManager
            ->getList($activity->getAccount());
        $activityContext = $this->activityContextFactory
            ->getContext($activity);

        return $this->render('activity/vo2max_info.html.twig', [
            'context' => $activityContext,
            'details' => new VO2maxCalculationDetailsDecorator($activityContext, $configList),
        ]);
    }

    /**
     * @throws NotFoundHttpException if the activity does not belong to the account
     */
    #[Route(path: '/activity/{id}/splits-info', requirements: [
        'id' => '\d+',
    ], methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_USER')]
    public function splitsInfoAction(int $id, Request $request, #[CurrentUser] Account $account): Response
    {
        $context = $this->getPresentationContext($id, $account);

        if (! $context->hasTrackdata()) {
            return $this->render('activity/tool/not_possible.html.twig');
        }

        $options = LapWindowOptions::fromRequest($request);
        $formAction = $this->generateUrl('runalyze_core_activity_view_splitsinfo', [
            'id' => $id,
        ]);

        $window = new LapWindow($context, $options, $formAction, $this->translator);

        return $this->legacyContentResponseFactory->create(
            $this->renderView('activity/tool/splits_info.html.twig', $window->templateData()),
            $request
        );
    }

    /**
     * @throws NotFoundHttpException
     */
    #[Route(path: '/activity/{id}/elevation-info', requirements: [
        'id' => '\d+',
    ], methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function elevationInfoAction(int $id, Request $request, TerrainChartFactory $terrainCharts, ElevationInfoPresenter $presenter, #[CurrentUser] Account $account): Response
    {
        $context = $this->getPresentationContext($id, $account);

        if (! $context->hasRoute() || ! $context->route()->hasElevations()) {
            return $this->render('activity/tool/not_possible.html.twig');
        }

        $configuration = $this->configurationManager->getList($account);
        $plot = $terrainCharts->createAlgorithms(
            $context,
            $configuration->getGeneral()->getDistanceUnitSystem(),
            $configuration->getActivityView()->getElevationCalculationThreshold()
        );
        return $this->legacyContentResponseFactory->create(
            $this->renderView('activity/tool/elevation_info.html.twig', [
                ...$presenter->templateData($context, $configuration),
                'plot' => $plot->templateData(),
            ]),
            $request
        );
    }

    /**
     * @throws AccessDeniedException if the CSRF token is invalid
     * @throws NotFoundHttpException if the activity does not exist or does not belong to the account
     */
    #[Route(path: '/activity/{id}/use-calculated-elevation', name: 'activity-use-calculated-elevation', requirements: [
        'id' => '\d+',
    ], methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function useCalculatedElevationAction(Request $request, int $id, #[CurrentUser] Account $account): Response
    {
        if (! $this->isCsrfTokenValid('activity-elevation', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        $activity = $this->getTraining($id);
        if (! $activity instanceof Training) {
            throw $this->createNotFoundException('Activity not found.');
        }

        $this->checkThatEntityBelongsToActivity($activity, $account);
        $activity->getAdapter()
            ->useElevationFromRoute();
        $this->trainingRepository
            ->save($activity);
        $this->legacyCache
            ->clearActivityCache($activity);

        return $this->redirectToRoute('runalyze_core_activity_view_elevationinfo', [
            'id' => $id,
        ], Response::HTTP_SEE_OTHER);
    }

    #[Route(path: '/activity/{id}/time-series-info', name: 'activity-tool-time-series-info', requirements: [
        'id' => '\d+',
    ], methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function timeSeriesInfoAction(int $id, #[CurrentUser] Account $account): Response
    {
        $trackdata = $this->trackdataRepository
            ->findForActivity($id, $account);

        if (! $trackdata instanceof Trackdata) {
            return $this->render('activity/tool/not_possible.html.twig');
        }

        $trackdataModel = $trackdata->getLegacyModel();

        if (! $trackdataModel->has(TrackdataModel::TIME)) {
            return $this->render('activity/tool/not_possible.html.twig');
        }

        $paceUnit = PaceEnum::get(
            $this->trainingRepository
                ->getSpeedUnitFor($id, $account->requireId())
        );

        $statistics = new TimeSeriesStatistics($trackdataModel);
        $statistics->calculateStatistics([0.1, 0.9]);

        return $this->render('activity/tool/time_series_statistics.html.twig', [
            'statistics' => $statistics,
            'paceAverage' => $trackdataModel->totalPace(),
            'paceUnit' => $paceUnit,
        ]);
    }

    #[Route(path: '/activity/{id}/sub-segments-info', name: 'activity-tool-sub-segments-info', requirements: [
        'id' => '\d+',
    ], methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function subSegmentInfoAction(int $id, #[CurrentUser] Account $account): Response
    {
        $trackdata = $this->trackdataRepository
            ->findForActivity($id, $account);

        if (! $trackdata instanceof Trackdata) {
            return $this->render('activity/tool/not_possible.html.twig');
        }

        $trackdataModel = $trackdata->getLegacyModel();

        if (! $trackdataModel->has(TrackdataModel::TIME) || ! $trackdataModel->has(TrackdataModel::DISTANCE)) {
            return $this->render('activity/tool/not_possible.html.twig');
        }

        $paceUnit = PaceEnum::get(
            $this->trainingRepository
                ->getSpeedUnitFor($id, $account->requireId())
        );

        $statistics = new BestSubSegmentsStatistics($trackdataModel);
        $statistics->setDistancesToAnalyze([0.2, 1.0, 1.609, 3.0, 5.0, 10.0, 16.09, 21.1, 42.2, 50, 100]);
        $statistics->findDistanceSegments();
        $statistics->setTimesToAnalyze([30, 60, 120, 300, 600, 720, 1800, 3600, 7200]);
        $statistics->findTimeSegments();

        return $this->render('activity/tool/best_sub_segments.html.twig', [
            'statistics' => $statistics,
            'distanceArray' => $trackdataModel->distance(),
            'paceUnit' => $paceUnit,
        ]);
    }

    /**
     * @throws NotFoundHttpException
     */
    #[Route(path: '/activity/{id}/climb-score', name: 'activity-tool-climb-score', requirements: [
        'id' => '\d+',
    ], methods: ['GET'])]
    public function climbScoreAction(int $id, #[CurrentUser] ?Account $account = null): Response
    {
        $activity = $this->getTraining($id);

        if (! $activity instanceof Training) {
            throw $this->createNotFoundException('No activity found.');
        }

        $isOwnActivity = $account instanceof Account && $activity->getAccount()
            ->getId() == $account->getId();

        if (! $activity->isPublic() && ! $isOwnActivity) {
            throw $this->createNotFoundException('No activity found.');
        }

        $activityContext = $this->activityContextFactory
            ->getContext($activity);

        if (! $activityContext->hasTrackdata() || ! $activityContext->hasRoute()) {
            return $this->render('activity/tool/not_possible.html.twig');
        }

        $route = $activity->getRoute();
        $elevations = $route?->getElevationsCorrected();
        $distances = $activity->getTrackdata()?->getDistance();

        if ($route instanceof RouteEntity && $elevations !== null && $distances !== null) {
            $route->setElevationsCorrected(
                new StepwiseElevationProfileFixer(5, StepwiseElevationProfileFixer::METHOD_VARIABLE_GROUP_SIZE)
                    ->fixStepwiseElevations(array_slice($elevations, 0, count($distances)), $distances)
            );
        }

        return $this->render('activity/tool/climb_score.html.twig', [
            'context' => $activityContext,
            'decorator' => $activityContext->getDecorator(),
            'paceUnit' => $activity->getSport()
                ->getSpeedUnit(),
        ]);
    }
}

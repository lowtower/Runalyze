<?php

namespace Runalyze\Bundle\CoreBundle\Controller\Activity;

use Doctrine\Persistence\ManagerRegistry;
use ElevationInfo;
use Frontend;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityDecorator;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationNotFoundException;
use Runalyze\Bundle\CoreBundle\Component\Activity\LapWindowOptions;
use Runalyze\Bundle\CoreBundle\Component\Activity\Tool\BestSubSegmentsStatistics;
use Runalyze\Bundle\CoreBundle\Component\Activity\Tool\TimeSeriesStatistics;
use Runalyze\Bundle\CoreBundle\Component\Activity\VO2maxCalculationDetailsDecorator;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\TerrainChartFactory;
use Runalyze\Bundle\CoreBundle\Controller\AppServiceSubscriberTrait;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Common\AccountRelatedEntityInterface;
use Runalyze\Bundle\CoreBundle\Entity\Trackdata;
use Runalyze\Bundle\CoreBundle\Entity\Training;
use Runalyze\Bundle\CoreBundle\Repository\TrackdataRepository;
use Runalyze\Bundle\CoreBundle\Repository\TrainingRepository;
use Runalyze\Bundle\CoreBundle\Services\Activity\ActivityContextFactory;
use Runalyze\Bundle\CoreBundle\Services\Activity\ActivityPresentationContextFactory;
use Runalyze\Bundle\CoreBundle\Services\Activity\ActivityShareMenu;
use Runalyze\Bundle\CoreBundle\Services\Activity\AgeGradeLookup;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;
use Runalyze\Bundle\CoreBundle\Services\LegacyCache;
use Runalyze\Bundle\CoreBundle\Services\LegacyContentResponseFactory;
use Runalyze\Bundle\CoreBundle\Services\LegacyPluginOutputRenderer;
use Runalyze\Metrics\Velocity\Unit\PaceEnum;
use Runalyze\Service\ElevationCorrection\StepwiseElevationProfileFixer;
use Runalyze\View\Activity\Context;
use Runalyze\View\Window\Laps\Window;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Contracts\Translation\TranslatorInterface;
use Throwable;
use TrainingView;

class ViewController extends AbstractController
{
    use AppServiceSubscriberTrait;

    public function __construct(
        protected ManagerRegistry $doctrine,
        private TokenStorageInterface $tokenStorage,
        private ParameterBagInterface $parameterBag,
        private ActivityContextFactory $activityContextFactory,
        private ActivityPresentationContextFactory $activityPresentationContextFactory,
        private ConfigurationManager $configurationManager,
        private LegacyCache $legacyCache,
        private RequestStack $requestStack,
        private LegacyPluginOutputRenderer $legacyPluginOutputRenderer,
        private LegacyContentResponseFactory $legacyContentResponseFactory,
        private readonly TranslatorInterface $translator
    ) {}

    /**
     * @throws NotFoundHttpException
     */
    private function getPresentationContext(int $id, Account $account): Context
    {
        try {
            return $this->activityPresentationContextFactory->create($id, $account);
        } catch (ActivityPresentationNotFoundException $activityPresentationNotFoundException) {
            throw $this->createNotFoundException('Activity not found.', $activityPresentationNotFoundException);
        }
    }

    protected function getTrainingRepository(): TrainingRepository
    {
        return $this->doctrine
            ->getRepository(Training::class);
    }

    protected function getTraining(int $id): ?Training
    {
        return $this->getTrainingRepository()
            ->find($id);
    }

    protected function getTrackdataRepository(): TrackdataRepository
    {
        return $this->doctrine
            ->getRepository(Trackdata::class);
    }

    /**
     * @throws NotFoundHttpException
     */
    protected function checkThatEntityBelongsToActivity(AccountRelatedEntityInterface $entity, ?Account $account = null): void
    {
        if ($entity->getAccount()->getId() != $account->getId()) {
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
    public function displayAction(Request $request, int $id, ActivityShareMenu $shareMenu, AgeGradeLookup $ageGradeLookup, ?Account $account = null): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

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
            new Frontend($this->tokenStorage, $this->parameterBag, translator: $this->translator);

            $owner = $activity->getAccount();
            $context = new Context($activity->getId(), $owner->getId(), ageGradeLookup: $ageGradeLookup->getLookup($owner), translator: $this->translator, configuration: $this->configurationManager->getList($owner));
            $repository = $this->getTrainingRepository();
            $view = new TrainingView(
                $context,
                $shareMenu->links($context, $request),
                $repository->getIdOfPreviousActivityForAccount($account, $id, $activity->getTime()),
                $repository->getIdOfNextActivityForAccount($account, $id, $activity->getTime()),
                $this->translator
            );

            return $this->legacyContentResponseFactory->create(
                $this->renderView('activity/training_view.html.twig', $view->templateData()),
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
    public function changePrivacyAction(Request $request, int $id, ?Account $account = null): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        if (! $this->isCsrfTokenValid('activity-privacy', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        $activity = $this->getTraining($id);
        if (! $activity instanceof Training) {
            throw $this->createNotFoundException('Activity not found.');
        }

        $this->checkThatEntityBelongsToActivity($activity, $account);
        $this->getTrainingRepository()
            ->save($activity->togglePrivacy());
        $this->legacyCache
            ->clearActivityCache($activity);

        return new Response();
    }

    /**
     * @throws NotFoundHttpException
     */
    #[Route(path: '/activity/{id}/vo2max-info', methods: ['GET'])]
    public function vo2maxInfoAction(int $id, ?Account $account = null): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        $activity = $this->getTraining($id);

        if (! $activity instanceof Training) {
            throw $this->createNotFoundException('Activity not found.');
        }

        $this->checkThatEntityBelongsToActivity($activity, $account);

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
     * @throws Throwable if the legacy laps window throws
     */
    #[Route(path: '/activity/{id}/splits-info', requirements: [
        'id' => '\d+',
    ], methods: ['GET', 'POST'])]
    public function splitsInfoAction(int $id, Request $request, ?Account $account = null): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        new Frontend($this->tokenStorage, $this->parameterBag, translator: $this->translator);
        $context = $this->getPresentationContext($id, $account);

        if (! $context->hasTrackdata()) {
            return $this->render('activity/tool/not_possible.html.twig');
        }

        $options = LapWindowOptions::fromRequest($request);
        $formAction = $this->generateUrl('runalyze_core_activity_view_splitsinfo', [
            'id' => $id,
        ]);

        return $this->legacyContentResponseFactory->create(
            $this->legacyPluginOutputRenderer->render(function () use ($context, $options, $formAction): void {
                $window = new Window($context, $options, $formAction, $this->translator);
                $window->display();
            })->getContent(),
            $request
        );
    }

    /**
     * @throws NotFoundHttpException
     * @throws Throwable if the legacy elevation info throws
     */
    #[Route(path: '/activity/{id}/elevation-info', requirements: [
        'id' => '\d+',
    ], methods: ['GET'])]
    public function elevationInfoAction(int $id, Request $request, TerrainChartFactory $terrainCharts, ?Account $account = null): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        if ($request->query->get('use-calculated-value') == 'true') {
            $activity = $this->getTraining($id);

            if (! $activity instanceof Training) {
                throw $this->createNotFoundException('Activity not found.');
            }

            $this->checkThatEntityBelongsToActivity($activity, $account);

            $activity->getAdapter()
                ->useElevationFromRoute();
            $this->getTrainingRepository()
                ->save($activity);
        }

        new Frontend($this->tokenStorage, $this->parameterBag, translator: $this->translator);
        $context = $this->getPresentationContext($id, $account);

        if (! $context->hasRoute()) {
            return $this->render('activity/tool/not_possible.html.twig');
        }

        $configuration = $this->configurationManager->getList($account);
        $plot = $terrainCharts->createAlgorithms(
            $context,
            $configuration->getGeneral()->getDistanceUnitSystem(),
            $configuration->getActivityView()->getElevationCalculationThreshold()
        );
        $plotHtml = $this->renderView('activity/training_view/plot.html.twig', $plot->templateData());

        return $this->legacyContentResponseFactory->create(
            $this->legacyPluginOutputRenderer->render(function () use ($context, $plotHtml): void {
                $elevationInfo = new ElevationInfo($context, $plotHtml, $this->translator);
                $elevationInfo->display();
            })->getContent(),
            $this->requestStack->getCurrentRequest()
        );
    }

    #[Route(path: '/activity/{id}/time-series-info', name: 'activity-tool-time-series-info', requirements: [
        'id' => '\d+',
    ], methods: ['GET'])]
    public function timeSeriesInfoAction(int $id, ?Account $account = null): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        $trackdata = $this->getTrackdataRepository()
            ->findForActivity($id, $account);

        if (! $trackdata instanceof Trackdata) {
            return $this->render('activity/tool/not_possible.html.twig');
        }

        $trackdataModel = $trackdata->getLegacyModel();
        $paceUnit = PaceEnum::get(
            $this->getTrainingRepository()
                ->getSpeedUnitFor($id, $account->getId())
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
    public function subSegmentInfoAction(int $id, ?Account $account = null): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        $trackdata = $this->getTrackdataRepository()
            ->findForActivity($id, $account);

        if (! $trackdata instanceof Trackdata) {
            return $this->render('activity/tool/not_possible.html.twig');
        }

        $trackdataModel = $trackdata->getLegacyModel();
        $paceUnit = PaceEnum::get(
            $this->getTrainingRepository()
                ->getSpeedUnitFor($id, $account->getId())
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
    public function climbScoreAction(int $id, ?Account $account = null): Response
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

        if (
            $activity->hasRoute() && $activity->getRoute()
                ->getElevationsCorrected() !== null
            && $activity->hasTrackdata() && $activity->getTrackdata()
                ->getDistance() !== null
        ) {
            $numDistance = count($activity->getTrackdata()->getDistance());
            $numElevations = count($activity->getRoute()->getElevationsCorrected());

            if ($numElevations > $numDistance) {
                $activity->getRoute()
                    ->setElevationsCorrected(array_slice($activity->getRoute()->getElevationsCorrected(), 0, $numDistance));
            }
        }

        if ($activity->getRoute()->getElevationsCorrected() !== null && $activity->getTrackdata()->getDistance() !== null) {
            $activity->getRoute()
                ->setElevationsCorrected(new StepwiseElevationProfileFixer(
                    5,
                    StepwiseElevationProfileFixer::METHOD_VARIABLE_GROUP_SIZE
                )->fixStepwiseElevations(
                    $activity->getRoute()
                        ->getElevationsCorrected(),
                    $activity->getTrackdata()
                        ->getDistance()
                ));
        }

        return $this->render('activity/tool/climb_score.html.twig', [
            'context' => $activityContext,
            'decorator' => new ActivityDecorator($activityContext, $this->translator),
            'paceUnit' => $activity->getSport()
                ->getSpeedUnit(),
        ]);
    }
}

<?php

namespace Runalyze\Bundle\CoreBundle\Controller;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationNotFoundException;
use Runalyze\Bundle\CoreBundle\Component\Activity\Export\Share\Facebook;
use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\TrainingView;
use Runalyze\Bundle\CoreBundle\Component\Map\ActivityRoute;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Training;
use Runalyze\Bundle\CoreBundle\EventListener\FramingProtectionListener;
use Runalyze\Bundle\CoreBundle\Repository\AccountRepository;
use Runalyze\Bundle\CoreBundle\Repository\TrainingRepository;
use Runalyze\Bundle\CoreBundle\Services\Activity\ActivityContextFactory;
use Runalyze\Bundle\CoreBundle\Services\Activity\ActivityFeedRenderer;
use Runalyze\Bundle\CoreBundle\Services\Activity\ActivityPresentationContextFactory;
use Runalyze\Bundle\CoreBundle\Services\Activity\AgeGradeLookup;
use Runalyze\Bundle\CoreBundle\Services\Activity\SharedActivityUrlGenerator;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;
use Runalyze\Bundle\CoreBundle\Services\Dashboard\DataBrowserFactory;
use Runalyze\Bundle\CoreBundle\Services\PrivacyGuard;
use Runalyze\Bundle\CoreBundle\Services\SharedAthleteStatisticsProvider;
use Runalyze\Bundle\CoreBundle\Services\SumPlotFactory;
use Runalyze\Plugins\Statistics\Statistiken\SummaryTableProvider;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class SharedController extends AbstractController
{
    public function __construct(
        private readonly TrainingRepository $trainingRepository,
        private readonly AccountRepository $accountRepository,
        private readonly ConfigurationManager $configurationManager,
        private readonly ActivityContextFactory $activityContextFactory,
        private readonly ActivityPresentationContextFactory $activityPresentationContextFactory,
        private readonly PrivacyGuard $privacyGuard,
        private readonly ActivityFeedRenderer $activityFeed,
        private readonly SharedAthleteStatisticsProvider $sharedAthleteStatisticsProvider,
        private readonly AgeGradeLookup $ageGradeLookup,
        private readonly TranslatorInterface $translator
    ) {}

    #[Route(path: '/shared/{activityHash}&{foo}&{bar}&{baz}', requirements: [
        'activityHash' => '[a-zA-Z0-9]+',
    ], defaults: [
        FramingProtectionListener::EMBEDDABLE => true,
    ], methods: ['GET'])]
    #[Route(path: '/shared/{activityHash}&{foo}&{bar}', requirements: [
        'activityHash' => '[a-zA-Z0-9]+',
    ], defaults: [
        FramingProtectionListener::EMBEDDABLE => true,
    ], methods: ['GET'])]
    #[Route(path: '/shared/{activityHash}&{foo}', requirements: [
        'activityHash' => '[a-zA-Z0-9]+',
    ], defaults: [
        FramingProtectionListener::EMBEDDABLE => true,
    ], methods: ['GET'])]
    #[Route(path: '/shared/{activityHash}', name: 'shared-activity', requirements: [
        'activityHash' => '[a-zA-Z0-9]+',
    ], defaults: [
        FramingProtectionListener::EMBEDDABLE => true,
    ], methods: ['GET'])]
    public function sharedTrainingAction(string $activityHash, Request $request, SharedActivityUrlGenerator $sharedActivityUrls): Response
    {
        $activityId = (int) base_convert($activityHash, 35, 10);
        $activity = $activityId > 0
            ? $this->trainingRepository->find($activityId)
            : null;

        if ($activity === null || ! $activity->isPublic()) {
            return $this->render('shared/invalid_activity.html.twig');
        }

        $account = $activity->getAccount();
        $publicList = $this->configurationManager
            ->getList($account)
            ->getPrivacy()
            ->isListPublic();

        return $this->renderSharedActivity($activity, $activityId, $publicList, $sharedActivityUrls, isIframe: $request->query->get('mode') == 'iframe');
    }

    private function renderSharedActivity(Training $activity, int $activityId, bool $publicList, SharedActivityUrlGenerator $sharedActivityUrls, bool $isIframe): Response
    {
        $account = $activity->getAccount();
        $activityContext = $this->activityContextFactory
            ->getContext($activity);
        $hasRoute = $activityContext->canShowMap() && $this->privacyGuard
            ->isMapVisible($activity, $activityContext->getRaceResult());
        $presentationContext = null;

        if (! $isIframe || $hasRoute) {
            $referenceYear = (int) $activity->getDateTime()->format('Y');

            try {
                $presentationContext = $this->activityPresentationContextFactory->create(
                    $activityId,
                    $account,
                    isShared: true,
                    ageGradeLookup: $this->ageGradeLookup->getLookup($account, $referenceYear),
                    ageGradeReferenceYear: $referenceYear
                );
            } catch (ActivityPresentationNotFoundException) {
                return $this->render('shared/invalid_activity.html.twig');
            }
        }

        $hasRoute = $hasRoute && $presentationContext instanceof ActivityPresentationContext && $presentationContext->hasRoute() && ! $presentationContext->hideMap();

        if ($isIframe) {
            return $this->render('shared/widget/iframe/base.html.twig', [
                'username' => $account->getUsername(),
                'hasPublicList' => $publicList,
                'context' => $activityContext,
                'route' => $hasRoute && $presentationContext instanceof ActivityPresentationContext ? new ActivityRoute(
                    'route-' . $activity->getId(),
                    $presentationContext->route(),
                    $this->translator,
                    $presentationContext->activityMapSettings(),
                    $presentationContext->trackdata()
                ) : false,
            ]);
        }

        if (! $presentationContext instanceof ActivityPresentationContext) {
            return $this->render('shared/invalid_activity.html.twig');
        }

        return $this->render('shared/activity/base.html.twig', [
            'username' => $account->getUsername(),
            'activity' => $activity,
            'hasPublicList' => $publicList,
            'activityUrl' => $sharedActivityUrls->generate($activityId),
            'activityHasRoute' => $hasRoute,
            'metaTitle' => new Facebook($presentationContext, translator: $this->translator)->metaTitle(),
            'view' => new TrainingView($presentationContext, $this->translator),
        ]);
    }

    #[Route(path: '/shared/{username}/', methods: ['GET'])]
    public function oldSharedUserAction(string $username): Response
    {
        return $this->redirectToRoute('shared-athlete', [
            'username' => $username,
        ], 301);
    }

    #[Route(path: '/athlete/{username}', name: 'shared-athlete', methods: ['GET'])]
    public function sharedUserAction(
        string $username,
        Request $request,
        SummaryTableProvider $summaryTables,
        SumPlotFactory $plotFactory,
        SharedActivityUrlGenerator $sharedActivityUrls,
        DataBrowserFactory $dataBrowserFactory
    ): Response {
        $account = $this->accountRepository->findForUsername($username);
        $configuration = $this->configurationManager->getList($account);
        $privacy = $configuration->getPrivacy();

        if (! $account instanceof Account || ! $privacy->isListPublic()) {
            return $this->render('shared/invalid_athlete.html.twig');
        }

        $athleteUrl = $this->generateUrl('shared-athlete', [
            'username' => $account->getUsername(),
        ]);

        if ($request->query->has('type')) {
            return $this->render('shared/athlete/base_plot_sum_data.html.twig', [
                'username' => $username,
                'hasPublicList' => true,
                'plot' => $plotFactory->create($account, $request->query, $athleteUrl, isShared: true),
            ]);
        }

        if ($privacy->isListWithStatistics()) {
            $onlyPublic = ! $privacy->isListShowingAllActivities();
            $accountStatistics = $this->trainingRepository
                ->getAccountStatistics($account, $onlyPublic);
            $firstActivity = $this->trainingRepository
                ->getStartTime($account, $onlyPublic);
            $yearComparisonTable = $summaryTables->years($account, $configuration->getGeneral()->getRunningSport(), public: true);
            $raceYearComparison = $this->sharedAthleteStatisticsProvider->getRaceYearComparison($account);
            $publicList = $this->configurationManager
                ->getList($account)
                ->getPrivacy()
                ->isListPublic();
        } else {
            $accountStatistics = null;
            $firstActivity = null;
            $yearComparisonTable = null;
            $raceYearComparison = null;
            $publicList = false;
        }

        return $this->render('shared/athlete/base.html.twig', [
            'account' => $account,
            'accountStatistics' => $accountStatistics,
            'firstActivity' => $firstActivity,
            'yearComparisonTable' => $yearComparisonTable,
            'raceYearComparison' => $raceYearComparison,
            'dataBrowser' => $dataBrowserFactory->create($account, $request->query->all(), $athleteUrl, $privacy->isListShowingAllActivities())
                ->templateData($sharedActivityUrls),
            'username' => $username,
            'hasPublicList' => $publicList,
        ]);
    }

    #[Route(path: '/athlete/{username}/feed', name: 'shared-athlete-feed', methods: ['GET'])]
    public function publicUserFeedAction(string $username): Response
    {
        $account = $this->accountRepository->findForUsername($username);
        $configuration = $this->configurationManager->getList($account);
        $privacy = $configuration->getPrivacy();

        $activities = ! $account instanceof Account || ! $privacy->isListPublic()
            ? []
            : $this->trainingRepository->getLatestActivities($account, 20, ! $privacy->isListShowingAllActivities());

        return new Response(
            $this->activityFeed->render(
                $username,
                $this->generateUrl('shared-athlete-feed', [
                    'username' => $username,
                ], UrlGeneratorInterface::ABSOLUTE_URL),
                $this->generateUrl('shared-athlete', [
                    'username' => $username,
                ], UrlGeneratorInterface::ABSOLUTE_URL),
                $activities,
                $configuration->getUnitSystem()
            ),
            Response::HTTP_OK,
            [
                'content-type' => 'text/xml',
            ]
        );
    }
}

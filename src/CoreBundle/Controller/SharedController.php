<?php

namespace Runalyze\Bundle\CoreBundle\Controller;

use Doctrine\Persistence\ManagerRegistry;
use Frontend;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationNotFoundException;
use Runalyze\Bundle\CoreBundle\Component\Activity\SharedAthleteRequest;
use Runalyze\Bundle\CoreBundle\Component\Map\ActivityRoute;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Training;
use Runalyze\Bundle\CoreBundle\Repository\AccountRepository;
use Runalyze\Bundle\CoreBundle\Repository\TrainingRepository;
use Runalyze\Bundle\CoreBundle\Services\Activity\ActivityContextFactory;
use Runalyze\Bundle\CoreBundle\Services\Activity\ActivityPresentationContextFactory;
use Runalyze\Bundle\CoreBundle\Services\Activity\AgeGradeLookup;
use Runalyze\Bundle\CoreBundle\Services\Activity\SharedActivityUrlGenerator;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;
use Runalyze\Bundle\CoreBundle\Services\Dashboard\DataBrowserFactory;
use Runalyze\Bundle\CoreBundle\Services\PrivacyGuard;
use Runalyze\Bundle\CoreBundle\Services\SharedAthleteStatisticsProvider;
use Runalyze\Bundle\CoreBundle\Services\SumPlotFactory;
use Runalyze\Export\Share\Facebook;
use Runalyze\Plugins\Statistics\Statistiken\SummaryTableProvider;
use Runalyze\View\Activity\Context;
use Runalyze\View\Activity\Feed;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use TrainingView;

class SharedController extends AbstractController
{
    use AppServiceSubscriberTrait;

    public function __construct(
        protected ManagerRegistry $doctrine,
        private TokenStorageInterface $tokenStorage,
        private ParameterBagInterface $parameterBag,
        private ConfigurationManager $configurationManager,
        private ActivityContextFactory $activityContextFactory,
        private ActivityPresentationContextFactory $activityPresentationContextFactory,
        private PrivacyGuard $privacyGuard,
        private Feed $activityFeed,
        private SharedAthleteRequest $sharedAthleteRequest,
        private SharedAthleteStatisticsProvider $sharedAthleteStatisticsProvider,
        private AgeGradeLookup $ageGradeLookup,
        private readonly TranslatorInterface $translator
    ) {}

    protected function getTrainingRepository(): TrainingRepository
    {
        return $this->doctrine
            ->getRepository(Training::class);
    }

    #[Route(path: '/shared/{activityHash}&{foo}&{bar}&{baz}', requirements: [
        'activityHash' => '[a-zA-Z0-9]+',
    ], methods: ['GET'])]
    #[Route(path: '/shared/{activityHash}&{foo}&{bar}', requirements: [
        'activityHash' => '[a-zA-Z0-9]+',
    ], methods: ['GET'])]
    #[Route(path: '/shared/{activityHash}&{foo}', requirements: [
        'activityHash' => '[a-zA-Z0-9]+',
    ], methods: ['GET'])]
    #[Route(path: '/shared/{activityHash}', name: 'shared-activity', requirements: [
        'activityHash' => '[a-zA-Z0-9]+',
    ], methods: ['GET'])]
    public function sharedTrainingAction(string $activityHash, Request $request, SharedActivityUrlGenerator $sharedActivityUrls): Response
    {
        $activityId = (int) base_convert($activityHash, 35, 10);
        /** @var ?Training $activity */
        $activity = $activityId > 0
            ? $this->doctrine
                ->getRepository(Training::class)->find($activityId)
            : null;

        if ($activity === null || ! $activity->isPublic()) {
            return $this->render('shared/invalid_activity.html.twig');
        }

        $account = $activity->getAccount();
        $publicList = $this->configurationManager
            ->getList($account)
            ->getPrivacy()
            ->isListPublic();

        return $this->sharedAthleteRequest->render($request, $account->getId(), function () use ($activity, $activityId, $account, $publicList, $request, $sharedActivityUrls): Response {
            new Frontend($this->tokenStorage, $this->parameterBag, translator: $this->translator, isSharedPage: true);

            $activityContext = $this->activityContextFactory
                ->getContext($activity);
            $hasRoute = $activityContext->canShowMap() && $this->privacyGuard
                ->isMapVisible($activity, $activityContext->getRaceResult());
            $isIframe = $request->query->get('mode') == 'iframe';
            $activityContextLegacy = null;

            if (! $isIframe || $hasRoute) {
                try {
                    $activityContextLegacy = $this->activityPresentationContextFactory->create(
                        $activityId,
                        $account,
                        isShared: true,
                        ageGradeLookup: $this->ageGradeLookup->getLookup($account)
                    );
                } catch (ActivityPresentationNotFoundException) {
                    return $this->render('shared/invalid_activity.html.twig');
                }
            }

            $hasRoute = $hasRoute && $activityContextLegacy instanceof Context && $activityContextLegacy->hasRoute() && ! $activityContextLegacy->hideMap();

            if ($isIframe) {
                return $this->render('shared/widget/iframe/base.html.twig', [
                    'username' => $account->getUsername(),
                    'hasPublicList' => $publicList,
                    'context' => $activityContext,
                    'route' => $hasRoute && $activityContextLegacy instanceof Context ? new ActivityRoute(
                        'route-' . $activity->getId(),
                        $activityContextLegacy->route(),
                        $activityContextLegacy->trackdata(),
                        translator: $this->translator,
                        configuration: $activityContextLegacy->configuration()
                    ) : false,
                ]);
            }

            if (! $activityContextLegacy instanceof Context) {
                return $this->render('shared/invalid_activity.html.twig');
            }

            return $this->render('shared/activity/base.html.twig', [
                'username' => $account->getUsername(),
                'activity' => $activity,
                'hasPublicList' => $publicList,
                'activityUrl' => $sharedActivityUrls->generate($activityId),
                'activityHasRoute' => $hasRoute,
                'metaTitle' => new Facebook($activityContextLegacy, translator: $this->translator)->metaTitle(),
                'view' => new TrainingView($activityContextLegacy, translator: $this->translator),
            ]);
        });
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
        /** @var AccountRepository $repository */
        $repository = $this->doctrine
            ->getRepository(Account::class);
        $account = $repository->findForUsername($username);
        $configuration = $this->configurationManager->getList($account);
        $privacy = $configuration->getPrivacy();

        if ($account === null || ! $privacy->isListPublic()) {
            return $this->render('shared/invalid_athlete.html.twig');
        }

        $athleteUrl = $this->generateUrl('shared-athlete', [
            'username' => $account->getUsername(),
        ]);

        return $this->sharedAthleteRequest->render($request, $account->getId(), function () use ($account, $username, $privacy, $configuration, $request, $summaryTables, $plotFactory, $athleteUrl, $sharedActivityUrls, $dataBrowserFactory): Response {
            new Frontend($this->tokenStorage, $this->parameterBag, translator: $this->translator, isSharedPage: true);

            if ($request->query->has('type')) {
                return $this->render('shared/athlete/base_plot_sum_data.html.twig', [
                    'username' => $username,
                    'hasPublicList' => true,
                    'plot' => $plotFactory->create($account, $request->query, $athleteUrl, isShared: true),
                ]);
            }

            if ($privacy->isListWithStatistics()) {
                $accountStatistics = $this->getTrainingRepository()
                    ->getAccountStatistics($account);
                $yearComparisonTable = $summaryTables->years($account, $configuration->getGeneral()->getRunningSport(), public: true);
                $raceYearComparison = $this->sharedAthleteStatisticsProvider->getRaceYearComparison($account);
                $publicList = $this->configurationManager
                    ->getList($account)
                    ->getPrivacy()
                    ->isListPublic();
            } else {
                $accountStatistics = null;
                $yearComparisonTable = null;
                $raceYearComparison = null;
                $publicList = false;
            }

            return $this->render('shared/athlete/base.html.twig', [
                'account' => $account,
                'accountStatistics' => $accountStatistics,
                'yearComparisonTable' => $yearComparisonTable,
                'raceYearComparison' => $raceYearComparison,
                'dataBrowser' => $dataBrowserFactory->create($account, $request->query->all(), $athleteUrl, $privacy->isListShowingAllActivities())
                    ->templateData($sharedActivityUrls),
                'username' => $username,
                'hasPublicList' => $publicList,
            ]);
        });
    }

    #[Route(path: '/athlete/{username}/feed', name: 'shared-athlete-feed', methods: ['GET'])]
    public function publicUserFeedAction(string $username): Response
    {
        /** @var AccountRepository $repository */
        $repository = $this->doctrine
            ->getRepository(Account::class);
        $account = $repository->findForUsername($username);
        $privacy = $this->configurationManager
            ->getList($account)
            ->getPrivacy();

        $feed = $this->activityFeed;
        $feed->setFeedTitle('RUNALYZE athlete ' . $username)
            ->setFeedUrl($this->generateUrl('shared-athlete-feed', [
                'username' => $username,
            ], UrlGeneratorInterface::ABSOLUTE_URL))
            ->setSiteUrl($this->generateUrl('shared-athlete', [
                'username' => $username,
            ], UrlGeneratorInterface::ABSOLUTE_URL))
            ->setFeedAuthor($username);
        $feed->setActivities(
            $account === null || ! $privacy->isListPublic()
                ? []
                : $this->getTrainingRepository()
                    ->getLatestActivities($account, 20, ! $privacy->isListShowingAllActivities())
        );

        return new Response(
            $feed->buildFeed(),
            Response::HTTP_OK,
            [
                'content-type' => 'text/xml',
            ]
        );
    }
}

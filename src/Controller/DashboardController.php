<?php

declare(strict_types=1);

namespace App\Controller;

use App\Component\Account\AccountLocalDate;
use App\Component\Activity\ActivityPresentationNotFoundException;
use App\Component\Activity\ActivitySummary;
use App\Component\Activity\TrainingView\TrainingView;
use App\Component\Date\LocalTime;
use App\Component\Search\SearchResultsFactory;
use App\Entity\Account;
use App\Plugin\Panel\PanelRegistry;
use App\Plugin\Statistics\StatisticsRegistry;
use App\Repository\TrainingRepository;
use App\Services\Activity\ActivityPresentationContextFactory;
use App\Services\Activity\ActivityShareMenu;
use App\Services\Activity\AgeGradeLookup;
use App\Services\Activity\SharedActivityUrlGenerator;
use App\Services\Dashboard\DashboardStatistics;
use App\Services\Dashboard\DashboardStatisticsProvider;
use App\Services\Dashboard\DataBrowserFactory;
use App\Services\Dashboard\MonthOverview;
use App\Services\Dashboard\MonthOverviewFactory;
use App\Services\Dashboard\WeekOverview;
use App\Services\Dashboard\WeekOverviewFactory;
use App\Services\PluginInstallationManager;
use App\Services\PluginSettingsProvider;
use App\Services\SumPlotFactory;
use DateInvalidTimeZoneException;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;
use Throwable;
use Twig\Markup;

class DashboardController extends AbstractPluginsAwareController
{
    private const int LATEST_ACTIVITIES = 5;

    public function __construct(
        PluginInstallationManager $pluginInstallationManager,
        PluginSettingsProvider $pluginSettingsProvider,
        PanelRegistry $panelRegistry,
        StatisticsRegistry $statisticsRegistry,
        TranslatorInterface $translator,
        private readonly TrainingRepository $trainingRepository,
        private readonly RequestStack $requestStack,
        private readonly ActivityShareMenu $shareMenu,
        private readonly SharedActivityUrlGenerator $sharedActivityUrls,
        private readonly AgeGradeLookup $ageGradeLookup,
        private readonly ClockInterface $clock,
        private readonly DataBrowserFactory $dataBrowserFactory,
        private readonly ActivityPresentationContextFactory $activityPresentationContextFactory,
        private readonly DashboardStatisticsProvider $statisticsProvider,
        private readonly SearchResultsFactory $searchResultsFactory,
        private readonly WeekOverviewFactory $weekOverviewFactory,
        private readonly MonthOverviewFactory $monthOverviewFactory
    ) {
        parent::__construct(
            $pluginInstallationManager,
            $pluginSettingsProvider,
            $panelRegistry,
            $statisticsRegistry,
            $translator
        );
    }

    /**
     * @throws Throwable if a dashboard plugin throws
     */
    #[Route(path: '/', name: 'base_url', methods: ['GET'])]
    public function indexAction(Request $request, #[CurrentUser] ?Account $account = null): Response
    {
        if (! $account instanceof Account || ! $this->isGranted('IS_AUTHENTICATED_REMEMBERED')) {
            return $this->redirectToRoute('login');
        }

        if ($request->isXmlHttpRequest()) {
            return $this->dashboardAction($request, $account);
        }

        return $this->redirectToRoute('dashboard');
    }

    /**
     * @throws Throwable if a dashboard plugin throws
     */
    #[Route(path: '/dashboard', name: 'dashboard', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function dashboardAction(Request $request, #[CurrentUser] Account $account): Response
    {
        return $this->render('dashboard/base.html.twig', [
            ...$this->weekOverview($request, $account),
            'panels' => $this->enabledPanels($request, $account),
            'statistics_content' => $this->renderRequestedActivity($request, $account),
        ]);
    }

    /**
     * @throws DateInvalidTimeZoneException if the timezone of the account is unavailable
     */
    #[Route(path: '/dashboard/week', name: 'dashboard-week', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function weekAction(Request $request, #[CurrentUser] Account $account): Response
    {
        return $this->render('dashboard/week/window.html.twig', $this->weekOverview($request, $account));
    }

    /**
     * @throws DateInvalidTimeZoneException if the timezone of the account is unavailable
     * @throws NotFoundHttpException if the selected activity does not belong to the account
     */
    #[Route(path: '/calendar', name: 'calendar', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function calendarAction(Request $request, #[CurrentUser] Account $account): Response
    {
        $today = new LocalTime(AccountLocalDate::localTimeFromInstant($account, $this->clock->now())->getTimestamp());
        $query = $request->query->all() + [
            'start' => $today->startOfMonth()->getTimestamp(),
            'end' => $today->endOfMonth()->getTimestamp(),
        ];

        return $this->render('dashboard/calendar.html.twig', [
            'data_browser' => $this->dataBrowserFactory->create($account, $query)->templateData($this->sharedActivityUrls),
            'statistics_content' => $this->renderRequestedActivity($request, $account),
        ]);
    }

    /**
     * @throws NotFoundHttpException if the selected activity does not belong to the account
     */
    #[Route(path: '/activities', name: 'activities', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function activitiesAction(Request $request, #[CurrentUser] Account $account): Response
    {
        return $this->render('dashboard/activities.html.twig', [
            'results' => $this->activityList($request, $account),
            'statistics_content' => $this->renderRequestedActivity($request, $account),
        ]);
    }

    #[Route(path: '/activities/list', name: 'activities-list', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function activityListAction(Request $request, #[CurrentUser] Account $account): Response
    {
        return $this->render('dashboard/activity_list_window.html.twig', [
            'results' => $this->activityList($request, $account),
        ]);
    }

    /**
     * @throws Throwable if a statistics plugin throws
     */
    #[Route(path: '/analysis', name: 'analysis', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function analysisAction(Request $request, #[CurrentUser] Account $account): Response
    {
        $statistics = $this->statisticsProvider->getStatistics($request);

        return $this->render('dashboard/analysis.html.twig', [
            'statistics_navigation' => $statistics->navigation,
            'statistics_content' => $this->renderStatistics($statistics, $request, $account),
        ]);
    }

    /**
     * @throws Throwable if the data browser throws
     */
    #[Route(path: '/databrowser', name: 'databrowser', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function dataBrowserAction(
        Request $request,
        #[CurrentUser]
        Account $account
    ): Response {
        return $this->render('dashboard/data_browser/fragment.html.twig', $this->dataBrowserFactory->create($account, $request->query->all())->templateData($this->sharedActivityUrls));
    }

    #[Route(path: '/activity-sum', name: 'activity-sum', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function activitySumAction(
        Request $request,
        SumPlotFactory $plotFactory,
        #[CurrentUser]
        Account $account
    ): Response {
        $plot = $plotFactory->create($account, $request->query, $this->generateUrl('activity-sum'));

        return $this->render('dashboard/activity_sum.html.twig', $plot);
    }

    /**
     * @return array{week: WeekOverview, month: MonthOverview, latest_activities: list<ActivitySummary>}
     *
     * @throws DateInvalidTimeZoneException if the timezone of the account is unavailable
     */
    private function weekOverview(Request $request, Account $account): array
    {
        $week = $this->weekOverviewFactory->create($account, $request->query->has('start') ? $request->query->getInt('start') : null);

        return [
            'week' => $week,
            'month' => $this->monthOverviewFactory->createForWeek($account, $week),
            'latest_activities' => $this->trainingRepository->findLatestSummaries($account, self::LATEST_ACTIVITIES),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function activityList(Request $request, Account $account): array
    {
        return $this->searchResultsFactory->create($account, [], $request->query->getInt('page', 1), withAllColumns: false)->templateData($this->sharedActivityUrls);
    }

    /**
     * @throws NotFoundHttpException if the selected activity does not belong to the account
     */
    private function renderRequestedActivity(Request $request, Account $account): ?Markup
    {
        return $request->query->has('id') ? $this->renderActivity($request->query->getInt('id'), $request, $account) : null;
    }

    /**
     * @throws NotFoundHttpException if the selected activity does not belong to the account
     * @throws Throwable if a statistics plugin throws
     */
    private function renderStatistics(DashboardStatistics $statistics, Request $request, Account $account): ?Markup
    {
        if ($statistics->activityId !== null) {
            return $this->renderActivity($statistics->activityId, $request, $account);
        }

        if ($statistics->pluginId === null) {
            return null;
        }

        $fragmentRequest = $request->duplicate();
        $fragmentRequest->headers->set('X-Requested-With', 'XMLHttpRequest');

        $this->requestStack->push($fragmentRequest);

        try {
            return new Markup((string) $this->getResponseFor($statistics->pluginId, $fragmentRequest, $account)->getContent(), 'UTF-8');
        } finally {
            $this->requestStack->pop();
        }
    }

    /**
     * @throws NotFoundHttpException if the activity does not belong to the account
     */
    private function renderActivity(int $id, Request $request, Account $account): Markup
    {
        try {
            $referenceYear = (int) AccountLocalDate::fromInstant($account, $this->clock->now())->format('Y');
            $context = $this->activityPresentationContextFactory->create(
                $id,
                $account,
                ageGradeLookup: $this->ageGradeLookup->getLookup($account, $referenceYear),
                ageGradeReferenceYear: $referenceYear
            );
        } catch (ActivityPresentationNotFoundException $activityPresentationNotFoundException) {
            throw $this->createNotFoundException('Activity not found.', $activityPresentationNotFoundException);
        }

        $time = $context->activity()->timestamp();
        $trainingView = new TrainingView(
            $context,
            $this->translator,
            $this->shareMenu->templateData($context, $request),
            $this->trainingRepository->getIdOfPreviousActivityForAccount($account, $id, $time),
            $this->trainingRepository->getIdOfNextActivityForAccount($account, $id, $time)
        );

        return new Markup($this->renderView('activity/training_view.html.twig', $trainingView->templateData()), 'UTF-8');
    }
}

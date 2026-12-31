<?php

declare(strict_types=1);

namespace App\Controller\Tools;

use App\Component\Account\AccountLocalDate;
use App\Component\Chart\ChartUnitFormatter;
use App\Component\Running\DanielsGilbertFormula;
use App\Component\Tool\Anova\AnovaDataQuery;
use App\Component\Tool\Anova\QueryGroup\QueryGroupFactory;
use App\Component\Tool\DatabaseCleanup\EquipmentStatisticsUpdater;
use App\Component\Tool\DatabaseCleanup\JobGeneral;
use App\Component\Tool\DatabaseCleanup\JobLoop;
use App\Component\Tool\Poster\Availability;
use App\Component\Tool\Poster\FileHandler;
use App\Component\Tool\TrendAnalysis\TrendAnalysisDataQuery;
use App\Component\Tool\VO2maxAnalysis\RaceSorting;
use App\Component\Tool\VO2maxAnalysis\VO2maxAnalysis;
use App\Entity\Account;
use App\Form\Tools\Anova\AnovaData;
use App\Form\Tools\Anova\AnovaType;
use App\Form\Tools\DatabaseCleanupType;
use App\Form\Tools\PosterType;
use App\Form\Tools\TrendAnalysis\TrendAnalysisData;
use App\Form\Tools\TrendAnalysis\TrendAnalysisType;
use App\Message\PosterGenerationMessage;
use App\Model\Prognosis\VO2max;
use App\Repository\SportRepository;
use App\Repository\TrainingRepository;
use App\Services\Configuration\ConfigurationManager;
use App\Services\HeartRateStatisticsUpdater;
use App\Services\Recalculation\RecalculationManager;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[IsGranted('ROLE_USER')]
class ToolsController extends AbstractController
{
    private const int RACES_PER_PAGE = 20;

    public function __construct(
        private readonly SportRepository $sportRepository,
        private readonly TrainingRepository $trainingRepository,
        private readonly Availability $posterAvailability,
        private readonly TranslatorInterface $translator,
        private readonly FileHandler $fileHandler,
        private readonly MessageBusInterface $messageBus,
        private readonly ConfigurationManager $configurationManager,
        private readonly Connection $cleanupConnection,
        #[Autowire(param: 'app.database_prefix')]
        private readonly string $databasePrefix,
        #[Autowire(param: 'app.poster_storage_period')]
        private readonly int $posterStoragePeriod
    ) {}

    /**
     * @throws AccessDeniedException if the user is not logged in
     */
    #[Route(path: '/tools/cleanup', name: 'tools-cleanup', methods: ['GET', 'POST'])]
    public function cleanupAction(Request $request, RecalculationManager $recalculationManager, EquipmentStatisticsUpdater $equipmentStatisticsUpdater, HeartRateStatisticsUpdater $heartRateStatisticsUpdater, #[CurrentUser] Account $account): Response
    {
        $defaultData = [];
        $form = $this->createForm(DatabaseCleanupType::class, $defaultData);
        $form->handleRequest($request);

        $messages = [];

        if ($form->isSubmitted() && $form->isValid()) {
            $requestData = $form->getData();
            // The general statistics are based on the values of the activities.
            $jobs = [
                new JobLoop(
                    $requestData,
                    $this->cleanupConnection,
                    $account->requireId(),
                    $this->databasePrefix,
                    $this->translator,
                    $this->configurationManager->getList($account),
                    $account->getGender()
                ),
                new JobGeneral(
                    $requestData,
                    $account,
                    $this->translator,
                    $recalculationManager,
                    $this->configurationManager,
                    $equipmentStatisticsUpdater,
                    $heartRateStatisticsUpdater
                ),
            ];

            foreach ($jobs as $job) {
                $job->run();
                array_push($messages, ...$job->messages());
            }

            if ($messages === []) {
                $this->addFlash('warning', $this->translator->trans('Please select at least one task.'));
            }

            if (! $request->isXmlHttpRequest()) {
                $this->addFlash('database_cleanup.messages', $messages);

                return $this->redirectToRoute('tools-cleanup', status: Response::HTTP_SEE_OTHER);
            }
        }

        return $this->render('tools/database_cleanup.html.twig', [
            'form' => $form->createView(),
            'messages' => $messages,
        ]);
    }

    /**
     * @throws AccessDeniedException if the user is not logged in
     */
    #[Route(path: '/tools/tables/vo2max-pace', name: 'tools-tables-vo2max-pace', methods: ['GET'])]
    public function tableVo2maxPaceAction(#[CurrentUser] Account $account): Response
    {
        $config = $this->configurationManager
            ->getList($account);
        $running = $this->sportRepository
            ->findOneBy([
                'id' => $config->getGeneral()->getRunningSport(),
                'account' => $account,
            ]);

        return $this->render('tools/tables/vo2max_paces.html.twig', [
            'activeTable' => 2,
            'currentVo2max' => $config->getCurrentVO2maxShape(),
            'formula' => new DanielsGilbertFormula(),
            'paceUnit' => $config->getUnitSystem()
                ->getPaceUnit($running),
        ]);
    }

    /**
     * @throws AccessDeniedException if the user is not logged in
     */
    #[Route(path: '/tools/tables/general-pace', name: 'tools-tables-general-pace', methods: ['GET'])]
    public function tableGeneralPaceAction(): Response
    {
        return $this->render('tools/tables/general_paces.html.twig', [
            'activeTable' => 3,
        ]);
    }

    /**
     * @throws AccessDeniedException if the user is not logged in
     */
    #[Route(path: '/tools/tables/vo2max', name: 'tools-tables-vo2max', methods: ['GET'])]
    #[Route(path: '/tools/tables', name: 'tools-tables', methods: ['GET'])]
    public function tableVo2maxRaceResultAction(): Response
    {
        $distances = [1.0, 3.0, 5.0, 10.0, 21.1, 42.2, 50.0];
        $timesFor = static fn (float $vo2max): array => array_map(new VO2max($vo2max)->getSeconds(...), $distances);
        $currentVo2max = $this->configurationManager
            ->getList()
            ->getCurrentVO2maxShape();
        $vo2maxValues = range(30, 80);

        return $this->render('tools/tables/vo2max.html.twig', [
            'activeTable' => 1,
            'currentVo2max' => $currentVo2max,
            'currentTimes' => $timesFor(round($currentVo2max)),
            'distances' => $distances,
            'timesByVo2max' => array_combine($vo2maxValues, array_map($timesFor, $vo2maxValues)),
        ]);
    }

    /**
     * @throws AccessDeniedException if the user is not logged in
     */
    #[Route(path: '/tools/vo2max-analysis', name: 'tools-vo2max-analysis', methods: ['GET'])]
    public function vo2maxAnalysisAction(
        #[CurrentUser]
        Account $account,
        #[MapQueryParameter]
        RaceSorting $sort = RaceSorting::Date,
        #[MapQueryParameter]
        bool $ascending = false,
        #[MapQueryParameter(options: [
            'min_range' => 1,
        ])]
        int $page = 1
    ): Response {
        $configuration = $this->configurationManager
            ->getList();
        $correctionFactor = $configuration->getVO2maxCorrectionFactor();

        $analysisTable = new VO2maxAnalysis(
            $this->trainingRepository,
            $configuration->getVO2max(),
            $this->translator
        );
        $races = $analysisTable->getAnalysisForAllRaces(
            $correctionFactor,
            $account,
            $configuration->getGeneral()
                ->getRunningSport()
        );

        $pages = max(1, (int) ceil(count($races) / self::RACES_PER_PAGE));
        $page = min($page, $pages);

        return $this->render('tools/vo2max_analysis.html.twig', [
            'races' => array_slice($sort->sort($races, $ascending), ($page - 1) * self::RACES_PER_PAGE, self::RACES_PER_PAGE),
            'sortings' => RaceSorting::cases(),
            'sorting' => $sort,
            'ascending' => $ascending,
            'page' => $page,
            'pages' => $pages,
            'vo2maxFactor' => $correctionFactor,
        ]);
    }

    /**
     * @throws AccessDeniedException if the user is not logged in
     */
    #[Route(path: '/tools/anova', name: 'tools-anova', methods: ['GET', 'POST'])]
    public function anovaAction(Request $request, QueryGroupFactory $queryGroups, ClockInterface $clock, #[CurrentUser] Account $account): JsonResponse|Response
    {
        $today = AccountLocalDate::fromInstant($account, $clock->now());
        $data = AnovaData::getDefault($this->sportRepository->findAllFor($account), [], $today);

        $form = $this->createForm(AnovaType::class, $data, [
            'action' => $this->generateUrl('tools-anova'),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted()) {
            if (! $form->isValid()) {
                return new JsonResponse([
                    'status' => 'There was a problem.',
                ]);
            }

            $unitSystem = $this->configurationManager
                ->getList($account)
                ->getUnitSystem();
            $query = new AnovaDataQuery($data, $queryGroups);
            $query->loadAllGroups($account);

            return new JsonResponse([
                'formatter' => ChartUnitFormatter::forConvertedValue($query->getValueUnit($unitSystem)),
                'groups' => $query->getResults(
                    $this->trainingRepository,
                    $account,
                    $unitSystem
                ),
            ]);
        }

        return $this->render('tools/anova/base.html.twig', [
            'form' => $form->createView(),
            'periods' => $this->analysisPeriods($account, $today),
        ]);
    }

    /**
     * @throws AccessDeniedException if the user is not logged in
     */
    #[Route(path: '/tools/trend-analysis', name: 'tools-trend-analysis', methods: ['GET', 'POST'])]
    public function trendAnalysisAction(Request $request, ClockInterface $clock, #[CurrentUser] Account $account): JsonResponse|Response
    {
        $today = AccountLocalDate::fromInstant($account, $clock->now());
        $data = TrendAnalysisData::getDefault($this->sportRepository->findAllFor($account), [], $today);

        $form = $this->createForm(TrendAnalysisType::class, $data, [
            'action' => $this->generateUrl('tools-trend-analysis'),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted()) {
            if (! $form->isValid()) {
                return new JsonResponse([
                    'status' => 'There was a problem.',
                ]);
            }

            $unitSystem = $this->configurationManager
                ->getList($account)
                ->getUnitSystem();
            $query = new TrendAnalysisDataQuery($data);

            return new JsonResponse([
                'formatter' => ChartUnitFormatter::forConvertedValue($query->getValueUnit($unitSystem)),
                'range' => [
                    'from' => $data->getDateFromTimestamp(),
                    'to' => $data->getDateToTimestamp(),
                ],
                'values' => $query->getResults(
                    $this->trainingRepository,
                    $account,
                    $unitSystem
                ),
            ]);
        }

        return $this->render('tools/trend-analysis/base.html.twig', [
            'form' => $form->createView(),
            'periods' => $this->analysisPeriods($account, $today),
        ]);
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function analysisPeriods(Account $account, DateTimeImmutable $today): array
    {
        $end = $today->format('Y-m-d');
        $periods = [
            [
                'value' => $today->modify('-6 months')->format('Y-m-d') . '/' . $end,
                'label' => $this->translator->trans('last 6 months'),
            ],
            [
                'value' => $today->modify('-12 months')->format('Y-m-d') . '/' . $end,
                'label' => $this->translator->trans('last 12 months'),
            ],
        ];

        $startTime = $this->configurationManager->getList($account)->getData()->getStartTime();
        $startYear = (int) gmdate('Y', $startTime);
        $currentYear = (int) $today->format('Y');

        if ($startTime !== 0 && $startYear < $currentYear) {
            foreach (range($currentYear, $startYear) as $year) {
                $periods[] = [
                    'value' => $year . '-01-01/' . $year . '-12-31',
                    'label' => (string) $year,
                ];
            }

            $periods[] = [
                'value' => gmdate('Y-m-d', $startTime) . '/' . $end,
                'label' => $this->translator->trans('entire period'),
            ];
        }

        return $periods;
    }

    /**
     * @throws AccessDeniedException if the user is not logged in
     * @throws TooManyRequestsHttpException if the account's poster generation quota is exhausted
     */
    #[Route(path: '/tools/poster', name: 'poster', methods: ['GET', 'POST'])]
    public function posterAction(
        Request $request,
        ClockInterface $clock,
        #[Target('poster_generation_account')]
        RateLimiterFactoryInterface $limiter,
        #[CurrentUser]
        Account $account
    ): Response {
        $form = $this->createForm(PosterType::class, options: [
            'default_year' => (int) AccountLocalDate::fromInstant($account, $clock->now())->format('Y') - 1,
        ]);
        $form->handleRequest($request);

        $formdata = $form->isSubmitted() && $form->isValid() ? $form->getData() : null;

        if ($formdata !== null) {
            $year = (int) $formdata['year'];
            $sportId = $formdata['sport']->requireId();

            $numberOfActivities = $this->trainingRepository->getNumberOfActivitiesFor($account, $year, $sportId);
            if ($numberOfActivities <= 1) {
                $this->addFlash('error', $this->translator->trans('There are not enough activities to generate a poster. Please change your selection.'));
            } else {
                $limit = $limiter->create((string) $account->getId())->consume();

                if (! $limit->isAccepted()) {
                    throw new TooManyRequestsHttpException(gmdate('D, d M Y H:i:s', $limit->getRetryAfter()->getTimestamp()) . ' GMT');
                }

                $this->messageBus->dispatch(new PosterGenerationMessage(
                    $account->requireId(),
                    $year,
                    $formdata['postertype'],
                    $sportId,
                    $formdata['title'],
                    (string) $formdata['size'],
                    $formdata['backgroundColor'],
                    $formdata['trackColor'],
                    $formdata['textColor'],
                    $formdata['raceColor']
                ));

                $this->addFlash('success', $this->translator->trans('The poster generation has been queued and you will receive a notification as soon as your poster is ready for download.'));

                if (! $request->isXmlHttpRequest()) {
                    return $this->redirectToRoute('poster', status: Response::HTTP_SEE_OTHER);
                }
            }
        }

        return $this->render('tools/poster.html.twig', [
            'form' => $form->createView(),
            'posterStoragePeriod' => $this->posterStoragePeriod,
            'listing' => $this->fileHandler->getFileList($account),
        ]);
    }

    /**
     * @throws AccessDeniedException if the user is not logged in
     * @throws NotFoundHttpException if the poster does not exist for the current account
     */
    #[Route(path: '/tools/poster/{name}', name: 'poster-download', requirements: [
        'name' => Requirement::CATCH_ALL,
    ], methods: ['GET', 'POST'])]
    public function posterDownloadAction(#[CurrentUser] Account $account, string $name = ''): Response
    {
        return $this->fileHandler->getPosterDownloadResponse($account, $name);
    }

    /**
     * @throws AccessDeniedException if the user is not logged in
     */
    #[Route(path: '/tools', name: 'tools', methods: ['GET'])]
    public function overviewAction(): Response
    {
        return $this->render('tools/tools_list.html.twig', [
            'posterAvailable' => $this->posterAvailability->isAvailable(),
        ]);
    }
}

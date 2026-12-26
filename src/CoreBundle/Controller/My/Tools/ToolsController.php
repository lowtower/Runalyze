<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Controller\My\Tools;

use Doctrine\DBAL\Connection;
use Runalyze\Bundle\CoreBundle\Component\Account\AccountLocalDate;
use Runalyze\Bundle\CoreBundle\Component\Chart\ChartUnitFormatter;
use Runalyze\Bundle\CoreBundle\Component\Running\DanielsGilbertFormula;
use Runalyze\Bundle\CoreBundle\Component\Tool\Anova\AnovaDataQuery;
use Runalyze\Bundle\CoreBundle\Component\Tool\Anova\QueryGroup\QueryGroupFactory;
use Runalyze\Bundle\CoreBundle\Component\Tool\DatabaseCleanup\EquipmentStatisticsUpdater;
use Runalyze\Bundle\CoreBundle\Component\Tool\DatabaseCleanup\JobGeneral;
use Runalyze\Bundle\CoreBundle\Component\Tool\DatabaseCleanup\JobLoop;
use Runalyze\Bundle\CoreBundle\Component\Tool\Poster\Availability;
use Runalyze\Bundle\CoreBundle\Component\Tool\Poster\FileHandler;
use Runalyze\Bundle\CoreBundle\Component\Tool\TrendAnalysis\TrendAnalysisDataQuery;
use Runalyze\Bundle\CoreBundle\Component\Tool\VO2maxAnalysis\VO2maxAnalysis;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Form\Tools\Anova\AnovaData;
use Runalyze\Bundle\CoreBundle\Form\Tools\Anova\AnovaType;
use Runalyze\Bundle\CoreBundle\Form\Tools\DatabaseCleanupType;
use Runalyze\Bundle\CoreBundle\Form\Tools\PosterType;
use Runalyze\Bundle\CoreBundle\Form\Tools\TrendAnalysis\TrendAnalysisData;
use Runalyze\Bundle\CoreBundle\Form\Tools\TrendAnalysis\TrendAnalysisType;
use Runalyze\Bundle\CoreBundle\Message\PosterGenerationMessage;
use Runalyze\Bundle\CoreBundle\Model\Prognosis\VO2max;
use Runalyze\Bundle\CoreBundle\Repository\SportRepository;
use Runalyze\Bundle\CoreBundle\Repository\TrainingRepository;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;
use Runalyze\Bundle\CoreBundle\Services\HeartRateStatisticsUpdater;
use Runalyze\Bundle\CoreBundle\Services\LegacyCache;
use Runalyze\Bundle\CoreBundle\Services\Recalculation\RecalculationManager;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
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
    #[Route(path: '/my/tools/cleanup', name: 'tools-cleanup', methods: ['GET', 'POST'])]
    public function cleanupAction(Request $request, RecalculationManager $recalculationManager, EquipmentStatisticsUpdater $equipmentStatisticsUpdater, HeartRateStatisticsUpdater $heartRateStatisticsUpdater, LegacyCache $legacyCache, #[CurrentUser] Account $account): Response
    {
        $defaultData = [];
        $form = $this->createForm(DatabaseCleanupType::class, $defaultData);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid() && $form->getData()['mode'] !== null) {
            $requestData = $form->getData();
            if ($requestData['mode'] === 'general') {
                $job = new JobGeneral(
                    $requestData,
                    $account,
                    $this->translator,
                    $recalculationManager,
                    $this->configurationManager,
                    $equipmentStatisticsUpdater,
                    $heartRateStatisticsUpdater,
                    $legacyCache
                );
            } else {
                $configuration = $this->configurationManager->getList($account);

                $job = new JobLoop(
                    $requestData,
                    $this->cleanupConnection,
                    $account->requireId(),
                    $this->databasePrefix,
                    $this->translator,
                    $legacyCache,
                    $configuration,
                    $account->getGender()
                );
            }

            $job->run();

            return $this->render('tools/database_cleanup/results.html.twig', [
                'messages' => $job->messages(),
            ]);
        }

        return $this->render('tools/database_cleanup/form.html.twig', [
            'form' => $form->createView(),
        ]);
    }

    /**
     * @throws AccessDeniedException if the user is not logged in
     */
    #[Route(path: '/my/tools/tables/vo2max-pace', name: 'tools-tables-vo2max-pace', methods: ['GET'])]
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
    #[Route(path: '/my/tools/tables/general-pace', name: 'tools-tables-general-pace', methods: ['GET'])]
    public function tableGeneralPaceAction(): Response
    {
        return $this->render('tools/tables/general_paces.html.twig', [
            'activeTable' => 3,
        ]);
    }

    /**
     * @throws AccessDeniedException if the user is not logged in
     */
    #[Route(path: '/my/tools/tables/vo2max', name: 'tools-tables-vo2max', methods: ['GET'])]
    #[Route(path: '/my/tools/tables', name: 'tools-tables', methods: ['GET'])]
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
    #[Route(path: '/my/tools/vo2max-analysis', name: 'tools-vo2max-analysis', methods: ['GET'])]
    public function vo2maxAnalysisAction(#[CurrentUser] Account $account): Response
    {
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

        return $this->render('tools/vo2max_analysis.html.twig', [
            'races' => $races,
            'vo2maxFactor' => $correctionFactor,
        ]);
    }

    /**
     * @throws AccessDeniedException if the user is not logged in
     */
    #[Route(path: '/my/tools/anova', name: 'tools-anova', methods: ['GET', 'POST'])]
    public function anovaAction(Request $request, QueryGroupFactory $queryGroups, #[CurrentUser] Account $account): JsonResponse|Response
    {
        $data = AnovaData::getDefault($this->sportRepository->findAllFor($account), []);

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
        ]);
    }

    /**
     * @throws AccessDeniedException if the user is not logged in
     */
    #[Route(path: '/my/tools/trend-analysis', name: 'tools-trend-analysis', methods: ['GET', 'POST'])]
    public function trendAnalysisAction(Request $request, #[CurrentUser] Account $account): JsonResponse|Response
    {
        $data = TrendAnalysisData::getDefault($this->sportRepository->findAllFor($account), []);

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
        ]);
    }

    /**
     * @throws AccessDeniedException if the user is not logged in
     * @throws TooManyRequestsHttpException if the account's poster generation quota is exhausted
     */
    #[Route(path: '/my/tools/poster', name: 'poster', methods: ['GET', 'POST'])]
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

                return $this->render('tools/poster_success.html.twig', [
                    'posterStoragePeriod' => $this->posterStoragePeriod,
                    'listing' => $this->fileHandler
                        ->getFileList($account),
                ]);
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
    #[Route(path: '/my/tools/poster/{name}', name: 'poster-download', requirements: [
        'name' => Requirement::CATCH_ALL,
    ], methods: ['GET', 'POST'])]
    public function posterDownloadAction(#[CurrentUser] Account $account, string $name = ''): Response
    {
        return $this->fileHandler->getPosterDownloadResponse($account, $name);
    }

    /**
     * @throws AccessDeniedException if the user is not logged in
     */
    #[Route(path: '/my/tools', name: 'tools', methods: ['GET'])]
    public function overviewAction(): Response
    {
        return $this->render('tools/tools_list.html.twig', [
            'posterAvailable' => $this->posterAvailability->isAvailable(),
        ]);
    }
}

<?php

namespace App\Controller\Activity;

use App\Component\Activity\ActivityPreview;
use App\Entity\Account;
use App\Entity\Common\AccountRelatedEntityInterface;
use App\Entity\Raceresult;
use App\Entity\Route as RouteEntity;
use App\Entity\Training;
use App\Form\ActivityType;
use App\Repository\RaceresultRepository;
use App\Repository\TrainingRepository;
use App\Services\Activity\ActivityContextFactory;
use App\Services\Activity\DataSeriesRemover;
use App\Services\Activity\HeartRateEnergyModelFactory;
use App\Services\AutomaticReloadFlagSetter;
use App\Services\Configuration\ConfigurationManager;
use App\Services\ElevationCorrection\Exception\InvalidResponseException;
use App\Services\ElevationCorrection\Exception\NoResponseException;
use App\Services\ElevationCorrection\Exception\OverQueryLimitException;
use App\Services\ElevationCorrection\Strategy\Geonames;
use App\Services\ElevationCorrection\Strategy\StrategyInterface;
use App\Services\ElevationCorrection\Strategy\TerrainTiles;
use App\Services\Import\ElevationCorrection;
use App\Services\RouteNameEvaluation\RouteNameEval;
use App\Services\RouteNameEvaluation\RouteNameEvalResult;
use Exception;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;
use Throwable;

#[IsGranted('ROLE_USER')]
class EditController extends AbstractController
{
    public function __construct(
        private readonly TrainingRepository $trainingRepository,
        private readonly RaceresultRepository $raceresultRepository,
        private readonly DataSeriesRemover $dataSeriesRemover,
        private readonly AutomaticReloadFlagSetter $automaticReloadFlagSetter,
        private readonly ActivityContextFactory $activityContextFactory,
        private readonly ElevationCorrection $elevationCorrection,
        private readonly ConfigurationManager $configurationManager,
        private readonly TerrainTiles $elevationCorrectionTerrainTiles,
        private readonly Geonames $elevationCorrectionGeonames,
        private readonly TranslatorInterface $translator,
        private readonly HeartRateEnergyModelFactory $heartRateEnergyModelFactory,
        private readonly RouteNameEval $routeNameEval
    ) {}

    protected function getTraining(int $id): ?Training
    {
        return $this->trainingRepository
            ->find($id);
    }

    /**
     * @throws NotFoundHttpException if the entity does not belong to the given account
     */
    protected function checkThatEntityBelongsToActivity(AccountRelatedEntityInterface $entity, Account $account): void
    {
        if ($entity->getAccount()?->getId() !== $account->getId()) {
            throw $this->createNotFoundException();
        }
    }

    /**
     * @throws NotFoundHttpException if the activity does not exist or does not belong to the account
     */
    #[Route(path: '/activity/{id}/edit', name: 'activity-edit', requirements: [
        'id' => '\d+',
    ], methods: ['GET', 'POST'])]
    public function activityEditAction(Request $request, int $id, #[CurrentUser] Account $account): RedirectResponse|Response
    {
        $activity = $this->getTraining($id);
        if (! $activity instanceof Training) {
            throw $this->createNotFoundException('Activity not found.');
        }

        $this->checkThatEntityBelongsToActivity($activity, $account);

        $form = $this->createForm(ActivityType::class, $activity, [
            'action' => $this->generateUrl('activity-edit', [
                'id' => $activity->getId(),
                'multi' => $request->query->getBoolean('multi') ? '1' : null,
            ]),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->trainingRepository
                ->ensureThatSportAndTypeAreManaged($activity);

            if ($form->has('data_series_remover')) {
                $this->dataSeriesRemover
                    ->handleRequest($form->get('data_series_remover')->getData(), $activity);
            }

            $raceResult = $activity->getRaceresult();

            if ($form->get('is_race')->getData() && ! $raceResult instanceof Raceresult) {
                $activity->setRaceresult(new Raceresult()->fillFromActivity($activity));
            } elseif (! $form->get('is_race')->getData() && $raceResult instanceof Raceresult) {
                $this->raceresultRepository->delete($raceResult);
                $activity->setRaceresult();
            }

            $this->trainingRepository
                ->save($activity);

            $this->addFlash('success', $this->translator->trans('Changes have been saved.'));
            $this->automaticReloadFlagSetter
                ->set(AutomaticReloadFlagSetter::FLAG_ALL);

            $nextId = $form->get('next-multi-editor')
                ->getData();

            if (is_numeric($nextId)) {
                return $this->redirectToRoute('activity-edit', [
                    'id' => (int) $nextId,
                    'multi' => '1',
                ]);
            }
        }

        $context = $this->activityContextFactory
            ->getContext($activity);
        $route = $activity->getRoute();

        return $this->render('activity/form.html.twig', [
            'form' => $form->createView(),
            'isNew' => false,
            'isMulti' => $request->query->getBoolean('multi'),
            'decorator' => $context->getDecorator(),
            'activity_id' => $activity->getId(),
            'prev_activity_id' => $this->trainingRepository
                ->getIdOfPreviousActivity($activity),
            'next_activity_id' => $this->trainingRepository
                ->getIdOfNextActivity($activity),
            'showElevationCorrectionLink' => $route instanceof RouteEntity && $route->hasGeohashes() && ! $route->hasCorrectedElevations(),
            'canLoadRouteName' => $this->routeNameEval->isPossible() && $route instanceof RouteEntity && $route->hasGeohashes(),
            'isPowerLocked' => $activity->isPowerCalculated() !== null,
            'heartRateEnergyModel' => $this->heartRateEnergyModelFactory->createFor($activity),
        ]);
    }

    /**
     * @throws AccessDeniedException if no account is resolved
     */
    #[Route(path: '/activity/multi-editor', name: 'multi-editor', methods: ['GET', 'POST'])]
    public function multiEditorAction(Request $request, #[CurrentUser] Account $account): Response
    {
        $ids = array_map(
            intval(...),
            array_filter(explode(',', $request->query->get('ids', '')))
        );

        return $this->getResponseForMultiEditor($ids, $account);
    }

    /**
     * @param int[] $activityIds
     */
    protected function getResponseForMultiEditor(array $activityIds, Account $account): Response
    {
        $previews = array_map(static fn (Training $activity): ActivityPreview => new ActivityPreview($activity), $this->trainingRepository
            ->getPartialEntitiesForPreview($activityIds, $account, 20));

        return $this->render('activity/multi_editor_navigation.html.twig', [
            'previews' => $previews,
        ]);
    }

    /**
     * @throws AccessDeniedException if the CSRF token is invalid
     * @throws NotFoundHttpException if the activity does not exist or does not belong to the account
     */
    #[Route(path: '/activity/{id}/delete', name: 'activity-delete', requirements: [
        'id' => '\d+',
    ], methods: ['POST'])]
    public function deleteAction(Request $request, int $id, #[CurrentUser] Account $account): Response
    {
        if (! $this->isCsrfTokenValid('activity-delete', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        $activity = $this->getTraining($id);
        if (! $activity instanceof Training) {
            throw $this->createNotFoundException('Activity not found.');
        }

        $this->checkThatEntityBelongsToActivity($activity, $account);

        $this->trainingRepository
            ->remove($activity);
        $this->automaticReloadFlagSetter
            ->set(AutomaticReloadFlagSetter::FLAG_ALL);

        if ($request->isXmlHttpRequest()) {
            return $this->render('activity/activity_has_been_removed.html.twig');
        }

        $this->addFlash('success', $this->translator->trans('Activity has been deleted.'));

        return $this->redirectToRoute('dashboard');
    }

    /**
     * @throws AccessDeniedException if the CSRF token is invalid
     * @throws NotFoundHttpException if the activity does not exist or does not belong to the account
     */
    #[Route(path: '/activity/{id}/elevation-correction', name: 'activity-elevation-correction', requirements: [
        'id' => '\d+',
    ], methods: ['POST'])]
    public function elevationCorrectionAction(Request $request, int $id, #[CurrentUser] Account $account): Response
    {
        if (! $this->isCsrfTokenValid('activity-elevation', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        $activity = $this->getTraining($id);
        if (! $activity instanceof Training) {
            throw $this->createNotFoundException('Activity not found.');
        }

        $this->checkThatEntityBelongsToActivity($activity, $account);

        $success = false;
        $specificErrorMessageAlreadyShown = false;

        $route = $activity->getRoute();

        if ($route instanceof RouteEntity) {
            $routeAdapter = $route->getAdapter();
            $strategy = null;

            if ($request->query->get('strategy') == 'none') {
                $routeAdapter->removeElevation();
                $this->addFlash('notice', $this->translator->trans('Corrected elevation data has been removed.'));
                $success = true;
            } else {
                $strategy = $this->getElevationCorrectionStrategyFromRequest($request->query->get('strategy'));

                if ($routeAdapter->correctElevation($this->elevationCorrection, $strategy)) {
                    $this->addFlash('success', $this->translator->trans('Elevation data has been corrected.'));
                    $success = true;
                } elseif (! $strategy instanceof StrategyInterface) {
                    $failures = $this->elevationCorrectionFailures();

                    if ($failures !== []) {
                        $this->addFlash('elevation_correction_failures', $failures);
                        $specificErrorMessageAlreadyShown = true;
                    }
                }
            }
        }

        if ($route instanceof RouteEntity && $success) {
            $this->adjustAndSaveRouteAndActivityForElevationCorrection($activity, $route);
        } elseif (! $specificErrorMessageAlreadyShown) {
            $this->addFlash('error', $this->translator->trans('Elevation data could not be retrieved.'));
        }

        return $this->render('util/flashmessages_only.html.twig', [
            'reloadActivityOverlay' => $success,
            'activityId' => $activity->getId(),
        ]);
    }

    /**
     * Returns the values for the form without saving them.
     *
     * @throws AccessDeniedException if the CSRF token is invalid
     * @throws NotFoundHttpException if the activity does not exist or does not belong to the account
     */
    #[Route(path: '/activity/{id}/route-name', name: 'activity-route-name', requirements: [
        'id' => '\d+',
    ], methods: ['POST'])]
    public function routeNameAction(Request $request, int $id, #[CurrentUser] Account $account): JsonResponse
    {
        if (! $this->isCsrfTokenValid('activity-route-name', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        $activity = $this->getTraining($id);
        if (! $activity instanceof Training) {
            throw $this->createNotFoundException('Activity not found.');
        }

        $this->checkThatEntityBelongsToActivity($activity, $account);

        $route = $activity->getRoute();

        try {
            $result = $route instanceof RouteEntity && $route->hasGeohashes()
                ? $this->routeNameEval->evaluate($activity->getSport(), $route, $activity->getDistance() ?? 0.0, isUserWaiting: true)
                : null;
        } catch (Exception) {
            return $this->json([
                'message' => $this->translator->trans('The route name could not be retrieved. Please try again later.'),
            ]);
        }

        if (! $result instanceof RouteNameEvalResult) {
            return $this->json([
                'message' => $this->translator->trans('No route name has been found.'),
            ]);
        }

        return $this->json([
            'routeName' => $result->getNames(),
            'notes' => $result->appendNotes($request->request->getString('notes')),
            'message' => $this->translator->trans('The route name has been filled in. It is saved together with the form.'),
        ]);
    }

    /**
     * @return list<array{source: string, reason: string}>
     */
    private function elevationCorrectionFailures(): array
    {
        $exceptions = $this->elevationCorrection->getLastAttemptExceptions();
        $failures = [];

        foreach ($this->elevationCorrection->getLastAttemptReasons() as $strategyClass => $reason) {
            $failures[] = [
                'source' => match ($strategyClass) {
                    TerrainTiles::class => $this->translator->trans('Terrain Tiles'),
                    Geonames::class => 'Geonames',
                    default => $strategyClass,
                },
                'reason' => $reason === 'not_possible'
                    ? $this->translator->trans('not configured on this server')
                    : $this->reasonForMissingElevationData($exceptions[$strategyClass] ?? null),
            ];
        }

        return $failures;
    }

    /**
     * @param class-string<Throwable>|null $exceptionClass
     */
    private function reasonForMissingElevationData(?string $exceptionClass): string
    {
        return match (true) {
            $exceptionClass === null => $this->translator->trans('no data available for this location'),
            is_a($exceptionClass, OverQueryLimitException::class, true) => $this->translator->trans('query limit exceeded'),
            is_a($exceptionClass, NoResponseException::class, true) => $this->translator->trans('no response received (network error)'),
            is_a($exceptionClass, InvalidResponseException::class, true) => $this->translator->trans('request was rejected (check API configuration/credentials)'),
            default => $this->translator->trans('no data available for this location'),
        };
    }

    protected function adjustAndSaveRouteAndActivityForElevationCorrection(Training $activity, RouteEntity $route): void
    {
        $configuration = $this->configurationManager
            ->getList($activity->getAccount())
            ->getActivityView();

        $route->getAdapter()
            ->calculateElevation(
                $configuration->getElevationCalculationMethod(),
                $configuration->getElevationCalculationThreshold()
            );

        $activityAdapter = $activity->getAdapter();
        $activityAdapter->useElevationFromRoute();
        $activityAdapter->calculateClimbScore();

        $this->trainingRepository
            ->save($activity, true);

        $this->automaticReloadFlagSetter
            ->set(AutomaticReloadFlagSetter::FLAG_TRAINING_AND_DATA_BROWSER);
    }

    protected function getElevationCorrectionStrategyFromRequest(?string $string): ?StrategyInterface
    {
        if ($string === 'TerrainTiles') {
            return $this->elevationCorrectionTerrainTiles;
        }

        if ($string === 'Geonames') {
            return $this->elevationCorrectionGeonames;
        }

        return null;
    }
}

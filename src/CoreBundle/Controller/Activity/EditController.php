<?php

namespace Runalyze\Bundle\CoreBundle\Controller\Activity;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPreview;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Common\AccountRelatedEntityInterface;
use Runalyze\Bundle\CoreBundle\Entity\Raceresult;
use Runalyze\Bundle\CoreBundle\Entity\Route as RouteEntity;
use Runalyze\Bundle\CoreBundle\Entity\Training;
use Runalyze\Bundle\CoreBundle\Form\ActivityType;
use Runalyze\Bundle\CoreBundle\Repository\RaceresultRepository;
use Runalyze\Bundle\CoreBundle\Repository\TrainingRepository;
use Runalyze\Bundle\CoreBundle\Services\Activity\ActivityContextFactory;
use Runalyze\Bundle\CoreBundle\Services\Activity\DataSeriesRemover;
use Runalyze\Bundle\CoreBundle\Services\Activity\HeartRateEnergyModelFactory;
use Runalyze\Bundle\CoreBundle\Services\AutomaticReloadFlagSetter;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;
use Runalyze\Bundle\CoreBundle\Services\ElevationCorrection\Exception\InvalidResponseException;
use Runalyze\Bundle\CoreBundle\Services\ElevationCorrection\Exception\NoResponseException;
use Runalyze\Bundle\CoreBundle\Services\ElevationCorrection\Exception\OverQueryLimitException;
use Runalyze\Bundle\CoreBundle\Services\ElevationCorrection\Strategy\Geonames;
use Runalyze\Bundle\CoreBundle\Services\ElevationCorrection\Strategy\GeoTiff;
use Runalyze\Bundle\CoreBundle\Services\ElevationCorrection\Strategy\StrategyInterface;
use Runalyze\Bundle\CoreBundle\Services\Import\ElevationCorrection;
use Runalyze\Bundle\CoreBundle\Services\LegacyCache;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[IsGranted('ROLE_USER')]
class EditController extends AbstractController
{
    public function __construct(
        private readonly TrainingRepository $trainingRepository,
        private readonly RaceresultRepository $raceresultRepository,
        private readonly DataSeriesRemover $dataSeriesRemover,
        private readonly LegacyCache $legacyCache,
        private readonly AutomaticReloadFlagSetter $automaticReloadFlagSetter,
        private readonly ActivityContextFactory $activityContextFactory,
        private readonly ElevationCorrection $elevationCorrection,
        private readonly ConfigurationManager $configurationManager,
        private readonly GeoTiff $elevationCorrectionGeoTiff,
        private readonly Geonames $elevationCorrectionGeonames,
        private readonly TranslatorInterface $translator,
        private readonly HeartRateEnergyModelFactory $heartRateEnergyModelFactory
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
            $this->legacyCache
                ->clearActivityCache($activity);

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

        $this->legacyCache
            ->clearActivityCache($activity);
        $this->trainingRepository
            ->remove($activity);
        $this->automaticReloadFlagSetter
            ->set(AutomaticReloadFlagSetter::FLAG_ALL);

        if ($request->isXmlHttpRequest()) {
            return $this->render('activity/activity_has_been_removed.html.twig');
        }

        $this->addFlash('success', 'Activity has been deleted.');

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
                    $this->addFlash('error_html', $this->buildElevationCorrectionErrorMessage($this->elevationCorrection, $this->translator));
                    $specificErrorMessageAlreadyShown = true;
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

    private function buildElevationCorrectionErrorMessage(
        ElevationCorrection $elevationCorrectionService,
        TranslatorInterface $translator
    ): string {
        $reasons = $elevationCorrectionService->getLastAttemptReasons();
        $exceptions = $elevationCorrectionService->getLastAttemptExceptions();

        $introText = $translator->trans('Elevation data could not be retrieved.');

        if ($reasons === []) {
            return sprintf('<p>%s</p>', htmlspecialchars($introText, ENT_QUOTES, 'UTF-8'));
        }

        $strategyLabels = [
            GeoTiff::class => $translator->trans('Local elevation data') . ' (SRTM)',
            Geonames::class => 'Geonames',
        ];

        $exceptionReasonLabels = [
            OverQueryLimitException::class => $translator->trans('query limit exceeded'),
            NoResponseException::class => $translator->trans('no response received (network error)'),
            InvalidResponseException::class => $translator->trans('request was rejected (check API configuration/credentials)'),
        ];

        $reasonLabels = [
            'not_possible' => $translator->trans('not configured on this server'),
            'no_data' => $translator->trans('no data available for this location'),
        ];

        $listItems = '';

        foreach ($reasons as $strategyClass => $reason) {
            $label = $strategyLabels[$strategyClass] ?? $strategyClass;
            $reasonText = $reasonLabels[$reason] ?? $reason;

            if ($reason === 'no_data' && isset($exceptions[$strategyClass])) {
                $exceptionClass = $exceptions[$strategyClass];
                $parentClasses = class_parents($exceptionClass);
                $candidateClasses = array_merge(
                    [$exceptionClass],
                    $parentClasses !== false ? array_values($parentClasses) : []
                );

                foreach ($candidateClasses as $candidateClass) {
                    if (isset($exceptionReasonLabels[$candidateClass])) {
                        $reasonText = $exceptionReasonLabels[$candidateClass];
                        break;
                    }
                }
            }

            $listItems .= sprintf(
                '<li><strong>%s</strong>: %s</li>',
                $label,
                $reasonText
            );
        }

        return sprintf(
            '<p>%s</p><ul>%s</ul>',
            htmlspecialchars($introText, ENT_QUOTES, 'UTF-8'),
            $listItems
        );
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

        $this->legacyCache
            ->clearActivityCache($activity);
        $this->automaticReloadFlagSetter
            ->set(AutomaticReloadFlagSetter::FLAG_TRAINING_AND_DATA_BROWSER);
    }

    protected function getElevationCorrectionStrategyFromRequest(?string $string): ?StrategyInterface
    {
        if ($string === 'GeoTIFF') {
            return $this->elevationCorrectionGeoTiff;
        }

        if ($string === 'Geonames') {
            return $this->elevationCorrectionGeonames;
        }

        return null;
    }
}

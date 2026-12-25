<?php

namespace Runalyze\Bundle\CoreBundle\Controller\Activity;

use DateMalformedStringException;
use Exception;
use LogicException;
use Runalyze\Bundle\CoreBundle\Component\Account\AccountLocalDate;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityContext;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPreview;
use Runalyze\Bundle\CoreBundle\Component\Tool\UploadFilename;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Raceresult;
use Runalyze\Bundle\CoreBundle\Entity\Route as RouteEntity;
use Runalyze\Bundle\CoreBundle\Entity\Sport;
use Runalyze\Bundle\CoreBundle\Entity\Training;
use Runalyze\Bundle\CoreBundle\Form\ActivityType;
use Runalyze\Bundle\CoreBundle\Form\MultiImporterType;
use Runalyze\Bundle\CoreBundle\Repository\SportRepository;
use Runalyze\Bundle\CoreBundle\Repository\TrainingRepository;
use Runalyze\Bundle\CoreBundle\Services\Activity\HeartRateEnergyModelFactory;
use Runalyze\Bundle\CoreBundle\Services\AutomaticReloadFlagSetter;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;
use Runalyze\Bundle\CoreBundle\Services\Import\ActivityCache;
use Runalyze\Bundle\CoreBundle\Services\Import\ActivityContextAdapterFactory;
use Runalyze\Bundle\CoreBundle\Services\Import\ActivityDataContainerFilter;
use Runalyze\Bundle\CoreBundle\Services\Import\ActivityDataContainerToActivityContextConverter;
use Runalyze\Bundle\CoreBundle\Services\Import\ActivityUploadDirectory;
use Runalyze\Bundle\CoreBundle\Services\Import\FileImporter;
use Runalyze\Bundle\CoreBundle\Services\Import\FileImportResultCollection;
use Runalyze\Parser\Activity\Common\Data\ActivityDataContainer;
use Runalyze\Util\LocalTime;
use Runalyze\Util\ServerParams;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[IsGranted('ROLE_USER')]
class CreateController extends AbstractController
{
    public function __construct(
        private readonly TrainingRepository $trainingRepository,
        private readonly SportRepository $sportRepository,
        private readonly FileImporter $fileImporter,
        private readonly ActivityDataContainerFilter $activityDataContainerFilter,
        private readonly ConfigurationManager $configurationManager,
        private readonly ActivityDataContainerToActivityContextConverter $activityDataContainerToActivityContextConverter,
        private readonly ActivityCache $activityCache,
        private readonly TranslatorInterface $translator,
        private readonly ActivityContextAdapterFactory $activityContextAdapterFactory,
        private readonly AutomaticReloadFlagSetter $automaticReloadFlagSetter,
        private readonly ActivityUploadDirectory $uploadDirectory,
        private readonly ClockInterface $clock,
        private readonly HeartRateEnergyModelFactory $heartRateEnergyModelFactory
    ) {}

    #[Route(path: '/activity/add', name: 'activity-add', methods: ['GET'])]
    public function createAction(#[CurrentUser] Account $account): Response
    {
        $defaultUploadMode = $this->configurationManager
            ->getList($account)
            ->getActivityForm()
            ->get('TRAINING_CREATE_MODE');

        if ($defaultUploadMode == 'form') {
            return $this->forward(self::class . '::newAction');
        }

        return $this->getUploadFormResponse();
    }

    /**
     * @throws AccessDeniedException
     * @throws BadRequestHttpException
     */
    #[Route(path: '/activity/upload', name: 'activity-upload', methods: ['GET', 'POST'])]
    public function uploadAction(Request $request, #[CurrentUser] Account $account): Response
    {
        if ($request->query->has('file') && $request->query->has('files')) {
            throw new BadRequestHttpException('Ambiguous activity upload.');
        }

        $detectPauses = $this->configurationManager
            ->getList($account)
            ->getActivityForm()
            ->isAutomaticPauseDetectionActivated();

        if ($request->query->has('file')) {
            $path = $this->getImportFilePath($account, $request->query->getString('file'));
            $results = $this->fileImporter->importSingleFile($path, $detectPauses);
        } elseif ($request->query->has('files')) {
            $names = explode(';', $request->query->getString('files'));
            $paths = array_map(fn (string $name): string => $this->getImportFilePath($account, $name), $names);
            if (count($paths) !== count(array_unique($paths))) {
                throw new BadRequestHttpException('Duplicate activity upload.');
            }

            $results = $this->fileImporter->importFiles($paths, $detectPauses);
        } else {
            return $this->getUploadFormResponse();
        }

        return $this->getResponseForImportResults($results, $account, $request);
    }

    /**
     * @throws BadRequestHttpException
     */
    private function getImportFilePath(Account $account, string $fileName): string
    {
        $fileName = UploadFilename::normalize($fileName);
        if ($fileName === null || UploadFilename::fromClientOriginalName($fileName) !== $fileName) {
            throw new BadRequestHttpException('Invalid import file name.');
        }

        $path = $this->uploadDirectory->path($account) . '/' . $fileName;
        if (! is_file($path) || is_link($path)) {
            throw new BadRequestHttpException('Invalid or expired activity upload.');
        }

        return $path;
    }

    protected function getResponseForImportResults(FileImportResultCollection $results, Account $account, Request $request): Response
    {
        $results->completeAndFilterResults($this->activityDataContainerFilter);

        foreach ($results as $result) {
            $exception = $result->getException();

            if ($exception instanceof Exception) {
                $this->addFlash('error', sprintf('%s: %s', pathinfo($result->getOriginalFileName(), PATHINFO_BASENAME), $exception->getMessage()));
            }
        }

        $numActivities = $results->getTotalNumberOfActivities();

        if ($numActivities === 1) {
            return $this->getResponseForNewSingleActivity(
                $this->containerToActivity($this->findFirstActivityDataContainer($results), $account),
                $request
            );
        }

        if ($numActivities > 1) {
            return $this->getResponseForMultipleNewActivities($results, $request, $account);
        }

        return $this->getUploadFormResponse();
    }

    /**
     * @throws LogicException
     */
    private function findFirstActivityDataContainer(FileImportResultCollection $results): ActivityDataContainer
    {
        foreach ($results as $result) {
            foreach ($result->getContainers() as $container) {
                return $container;
            }
        }

        throw new LogicException('Expected at least one activity data container to be present when getTotalNumberOfActivities() reported at least one activity.');
    }

    protected function getUploadFormResponse(): Response
    {
        $serverParams = new ServerParams();
        $maxFileSize = min($serverParams->getPostMaxSizeInBytes(), $serverParams->getUploadMaxFilesize());

        return $this->render('activity/import_upload.html.twig', [
            'maxFileSize' => $maxFileSize < PHP_INT_MAX ? $maxFileSize : false,
        ]);
    }

    protected function containerToActivity(ActivityDataContainer $container, Account $account): Training
    {
        return $this->activityDataContainerToActivityContextConverter->getActivityFor($container, $account);
    }

    protected function getResponseForMultipleNewActivities(FileImportResultCollection $results, Request $request, Account $account): Response
    {
        $activityHashes = [];
        $errors = [];
        $previews = [];

        foreach ($results as $result) {
            $exception = $result->getException();

            if ($exception instanceof Exception) {
                $errors[] = sprintf('%s: %s', basename($result->getOriginalFileName()), $exception->getMessage());
            } else {
                foreach ($result->getContainers() as $container) {
                    $activity = $this->containerToActivity($container, $account);
                    $activity->getAdapter()->setActivityIdIfEmpty();
                    $previews[] = new ActivityPreview($activity, $this->trainingRepository->isPossibleDuplicate($activity));
                    $activityHashes[] = $this->activityCache->save($activity);
                }
            }
        }

        $form = $this->createForm(MultiImporterType::class, $activityHashes, [
            'action' => $this->generateUrl('activity-multi-importer'),
        ]);
        $form->handleRequest($request);

        return $this->render('activity/multi_importer.html.twig', [
            'form' => $form->createView(),
            'errors' => $errors,
            'previews' => $previews,
        ]);
    }

    /**
     * @throws AccessDeniedException if the authenticated account is missing
     * @throws BadRequestHttpException if a staged import is invalid or expired
     */
    #[Route(path: '/activity/multi-import', name: 'activity-multi-importer', methods: ['POST'])]
    public function multiImporterAction(Request $request, #[CurrentUser] Account $account): RedirectResponse|Response
    {
        $form = $this->createForm(MultiImporterType::class, [], [
            'action' => $this->generateUrl('activity-multi-importer'),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $hashes = $form->get('activity')
                ->getData();

            if (! is_array($hashes) || $hashes === []) {
                return $this->redirectToRoute('activity-upload');
            }

            $activities = [];
            foreach ($hashes as $hash) {
                $activity = $this->activityCache->get($account, $hash);
                if (! $activity instanceof Training) {
                    throw new BadRequestHttpException('Invalid or expired activity import.');
                }

                $activities[$hash] = $activity;
            }

            $defaultLocation = $this->configurationManager
                ->getList($account)
                ->getActivityForm()
                ->getDefaultLocationForWeatherForecast();
            $activityIds = [];

            foreach ($activities as $hash => $activity) {
                $activity->setAccount($account);
                $activity->getAdapter()
                    ->setAccountToRelatedEntities();

                $context = new ActivityContext($activity, Route: $activity->getRoute());
                $this->activityContextAdapterFactory->getAdapterFor($context)
                    ->guessWeatherConditions($defaultLocation, $account);

                $activityIds[] = $this->trainingRepository->save($activity, true);
                $this->activityCache->remove($account, $hash);
            }

            $this->automaticReloadFlagSetter->set(AutomaticReloadFlagSetter::FLAG_ALL);

            if ($form->get('show_multi_editor')->getData()) {
                return $this->redirectToRoute('multi-editor', [
                    'ids' => implode(',', $activityIds),
                ]);
            }

            $this->addFlash('success', $this->translator->trans('The activities have been successfully imported.'));

            return $this->render('util/close_overlay.html.twig');
        }

        return $this->redirectToRoute('activity-upload');
    }

    #[Route(path: '/activity/new', name: 'activity-new', methods: ['GET', 'POST'])]
    public function newAction(Request $request, #[CurrentUser] Account $account): Response
    {
        $sport = $this->getMainSport($account);

        if (! $sport instanceof Sport) {
            $this->addFlash('error', $this->translator->trans('You need to create a sport before you can add an activity.'));

            return $this->redirectToRoute('settings-sports');
        }

        return $this->getResponseForNewSingleActivity(
            $this->getDefaultNewActivity($account, $sport, $this->getRequestedTime($request)),
            $request,
            false
        );
    }

    private function getRequestedTime(Request $request): ?int
    {
        if (! $request->query->has('date')) {
            return null;
        }

        try {
            return LocalTime::fromString($request->query->getString('date'))->getTimestamp();
        } catch (DateMalformedStringException) {
            return null;
        }
    }

    protected function getResponseForNewSingleActivity(Training $activity, Request $request, bool $setCache = true): Response
    {
        $form = $this->createForm(ActivityType::class, $activity, [
            'action' => $this->generateUrl('activity-new'),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->handleSubmitOfNewActivityForm($activity, $form);

            $this->addFlash('success', $this->translator->trans('The activity has been successfully created.'));
            $this->automaticReloadFlagSetter->set(AutomaticReloadFlagSetter::FLAG_ALL);

            return $this->render('util/close_overlay.html.twig');
        }

        if (! $form->isSubmitted() && $setCache) {
            $form->get('temporaryHash')
                ->setData($this->activityCache->save($activity));
        }

        $activity->getAdapter()->setActivityIdIfEmpty();

        return $this->render('activity/form.html.twig', [
            'form' => $form->createView(),
            'isNew' => true,
            'isDuplicate' => $this->trainingRepository->isPossibleDuplicate($activity),
            'isPowerLocked' => $activity->isPowerCalculated() !== null,
            'heartRateEnergyModel' => $this->heartRateEnergyModelFactory->createFor($activity),
            'prev_activity_id' => null,
            'next_activity_id' => null,
            'activity_id' => null,
            'isMulti' => (bool) ($request->attributes->get('multi') ?? $request->query->get('multi') ?? $request->request->get('multi') ?? false),
        ]);
    }

    /**
     * @param FormInterface<covariant Training> $form
     * @throws BadRequestHttpException if the staged import is invalid or expired
     */
    protected function handleSubmitOfNewActivityForm(Training $newActivity, FormInterface $form): void
    {
        $account = $newActivity->getAccount();
        $hash = $form->get('temporaryHash')->getData();
        $activity = $this->activityCache->get($account, $hash, $newActivity);

        if (! $activity instanceof Training) {
            throw new BadRequestHttpException('Invalid or expired activity import.');
        }

        $routeName = $activity->getRouteName() ?? '';

        if ($routeName !== '') {
            $route = $activity->getRoute() ?? new RouteEntity()->setAccount($activity->getAccount());
            $route->setName($routeName);
            $elevation = $activity->getElevation() ?? 0;

            if ($elevation !== 0 && $route->getElevation() === 0) {
                $route->setElevation($elevation);
            }

            $activity->setRoute($route);
        }

        if ($form->get('is_race')->getData()) {
            $raceResult = new Raceresult()->fillFromActivity($activity);
            $activity->setRaceresult($raceResult);
        }

        $this->trainingRepository
            ->save($activity);

        if (is_string($hash) && $hash !== '') {
            $this->activityCache->remove($account, $hash);
        }
    }

    protected function getDefaultNewActivity(Account $account, Sport $sport, ?int $time = null): Training
    {
        $activity = new Training();
        $activity->setAccount($account);
        $activity->setTime($time ?? AccountLocalDate::localTimeFromInstant($account, $this->clock->now())->getTimestamp());
        $activity->setSport($sport);
        $activity->setPublic(! $sport->getDefaultPrivacy());
        $activity->setType($sport->getDefaultType());

        return $activity;
    }

    protected function getMainSport(Account $account): ?Sport
    {
        $mainSportId = $this->configurationManager
            ->getList($account)
            ->getGeneral()
            ->getMainSport();
        $sport = $this->sportRepository->findThisOrAny($mainSportId, $account);

        if (! $sport instanceof Sport || $account->getId() != $sport->getAccount()->getId()) {
            return null;
        }

        return $sport;
    }
}

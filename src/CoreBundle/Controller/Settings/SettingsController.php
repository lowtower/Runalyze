<?php

namespace Runalyze\Bundle\CoreBundle\Controller\Settings;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Runalyze\Bundle\CoreBundle\Component\Dataset\Column\AbstractEquipment;
use Runalyze\Bundle\CoreBundle\Component\Dataset\Column\Tags;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetConfiguration;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetKey;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DbalDatasetMetadata;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Dataset;
use Runalyze\Bundle\CoreBundle\Form\Settings\AccountType;
use Runalyze\Bundle\CoreBundle\Form\Settings\ChangeMailType;
use Runalyze\Bundle\CoreBundle\Form\Settings\ChangePasswordType;
use Runalyze\Bundle\CoreBundle\Form\Settings\DatasetCollectionType;
use Runalyze\Bundle\CoreBundle\Form\Settings\DeleteAccountType;
use Runalyze\Bundle\CoreBundle\Repository\AccountRepository;
use Runalyze\Bundle\CoreBundle\Repository\DatasetRepository;
use Runalyze\Bundle\CoreBundle\Repository\EquipmentRepository;
use Runalyze\Bundle\CoreBundle\Repository\TagRepository;
use Runalyze\Bundle\CoreBundle\Services\AccountMailer;
use Runalyze\Bundle\CoreBundle\Services\AutomaticReloadFlagSetter;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationUpdater;
use Runalyze\Bundle\CoreBundle\Services\UserLocaleSynchronizer;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[IsGranted('ROLE_USER')]
class SettingsController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly AccountRepository $accountRepository,
        private readonly DatasetRepository $datasetRepository,
        private readonly EquipmentRepository $equipmentRepository,
        private readonly TagRepository $tagRepository,
        private readonly TranslatorInterface $translator,
        private readonly Connection $connection,
        #[Autowire(param: 'app.database_prefix')]
        private readonly string $databasePrefix,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly AutomaticReloadFlagSetter $automaticReloadFlagSetter,
        private readonly UserLocaleSynchronizer $localeSynchronizer,
        private readonly AccountMailer $accountMailer,
        private readonly ConfigurationManager $configurationManager,
        private readonly ConfigurationUpdater $configurationUpdater,
        private readonly ClockInterface $clock
    ) {}

    /**
     * @throws AccessDeniedException
     * @throws BadRequestHttpException
     */
    #[Route(path: '/settings/activity-form/field-visibility', name: 'settings-activity-form-field-visibility', methods: ['POST'])]
    public function activityFormFieldVisibilityAction(Request $request, #[CurrentUser] Account $account): Response
    {
        if (! $this->isCsrfTokenValid('activity-form-field-visibility', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        $key = $request->request->getString('key');
        $value = $request->request->getString('value');
        $defaults = $this->configurationManager->getList($account)
            ->getActivityForm()
            ->getDefaultVariables();

        if (! array_key_exists('FORMULAR_SHOW_' . $key, $defaults) || ! in_array($value, ['true', 'false'], true)) {
            throw new BadRequestHttpException('Invalid field visibility.');
        }

        $this->configurationUpdater->updateFieldVisibility($account, $key, $value);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    /**
     * @throws AccessDeniedException
     * @throws BadRequestHttpException
     */
    #[Route(path: '/settings/activity-view/map-layer', name: 'settings-activity-view-map-layer', methods: ['POST'])]
    public function activityViewMapLayerAction(Request $request, #[CurrentUser] Account $account): Response
    {
        if (! $this->isCsrfTokenValid('activity-view-map-layer', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        $layer = $request->request->getString('value');
        if (preg_match('/\A[A-Za-z0-9 ()_-]{1,64}\z/D', $layer) !== 1) {
            throw new BadRequestHttpException('Invalid map layer.');
        }

        $this->configurationUpdater->updateMapLayer($account, $layer);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    /**
     * @throws AccessDeniedException
     */
    #[Route(path: '/settings/account', name: 'settings-account', methods: ['GET', 'POST'])]
    public function settingsAccountAction(Request $request, #[CurrentUser] Account $account): Response
    {
        $currentLanguage = $account->getLanguage();
        $form = $this->createForm(AccountType::class, $account, [
            'action' => $this->generateUrl('settings-account'),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $formdata = $request->request->all($form->getName());

            if (isset($formdata['reset_configuration'])) {
                $this->configurationUpdater->resetToDefaults($account);
                $this->addFlash('success', $this->translator->trans('Default configuration has been restored!'));

                $this->automaticReloadFlagSetter->set(AutomaticReloadFlagSetter::FLAG_ALL);
            }

            if (isset($formdata['language'])) {
                $this->localeSynchronizer->apply($request, $account->getLanguage());

                if ($account->getLanguage() !== $currentLanguage) {
                    $this->automaticReloadFlagSetter->set(AutomaticReloadFlagSetter::FLAG_PAGE);
                }
            }

            $this->accountRepository
                ->save($account);

            $this->addFlash('success', $this->translator->trans('Your changes have been saved!'));
        }

        return $this->render('settings/account.html.twig', [
            'form' => $form->createView(),
            'language' => $account->getLanguage(),
        ]);
    }

    /**
     * @throws AccessDeniedException
     */
    #[Route(path: '/settings/password', name: 'settings-password', methods: ['GET', 'POST'])]
    public function settingsPasswordAction(Request $request, #[CurrentUser] Account $account): Response
    {
        $form = $this->createForm(ChangePasswordType::class, $account, [
            'action' => $this->generateUrl('settings-password'),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $formdata = $request->request->all($form->getName());
            $account->setPlainPassword($formdata['plainPassword']['first']);
            $this->hashPassword($account);
            $account->removeRequestedLinks();
            $this->accountRepository
                ->save($account);

            $this->addFlash('success', $this->translator->trans('Your new password has been saved!'));
        }

        return $this->render('settings/account-password.html.twig', [
            'form' => $form->createView(),
        ]);
    }

    /**
     * @throws AccessDeniedException
     */
    #[Route(path: '/settings/mail', name: 'settings-mail', methods: ['GET', 'POST'])]
    public function settingsMailAction(Request $request, #[CurrentUser] Account $account): Response
    {
        $form = $this->createForm(ChangeMailType::class, $account, [
            'action' => $this->generateUrl('settings-mail'),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->accountRepository
                ->save($account->removeRequestedLinks());
            $this->addFlash('success', $this->translator->trans('Your mail address has been changed!'));
        }

        return $this->render('settings/account-mail.html.twig', [
            'form' => $form->createView(),
        ]);
    }

    protected function hashPassword(Account $account): void
    {
        $account->setNewSalt();
        $account->setPassword($this->passwordHasher->hashPassword($account, $account->getPlainPassword()));
    }

    /**
     * @throws AccessDeniedException
     */
    #[Route(path: '/settings/account/delete', name: 'settings-account-delete', methods: ['GET', 'POST'])]
    public function windowDeleteAction(Request $request, #[CurrentUser] Account $account): Response
    {
        $form = $this->createForm(DeleteAccountType::class, null, [
            'action' => $this->generateUrl('settings-account-delete'),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $account->setNewDeletionHash($this->clock->now()->getTimestamp());
            $this->accountRepository
                ->save($account);

            $this->accountMailer->sendDeleteLinkTo($account);

            return $this->render('settings/account-delete-requested.html.twig');
        }

        return $this->render('settings/account-delete.html.twig', [
            'form' => $form->createView(),
        ]);
    }

    /**
     * @throws AccessDeniedException
     */
    #[Route(path: '/settings/dataset', name: 'settings-dataset-update', methods: ['POST'])]
    public function datasetPostAction(#[CurrentUser] Account $account, Request $request): RedirectResponse
    {
        $dataset = $this->datasetRepository
            ->findAllFor($account);

        $form = $this->createForm(DatasetCollectionType::class, [
            'datasets' => $dataset,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            foreach ($form->get('datasets')->getData() as $datasetObject) {
                /** @var Dataset $datasetObject */
                $datasetObject->setAccount($account);
                $this->entityManager->persist($datasetObject);
            }

            $this->entityManager->flush();
            $this->automaticReloadFlagSetter->set(AutomaticReloadFlagSetter::FLAG_DATA_BROWSER);
        }

        return $this->redirectToRoute('settings-dataset');
    }

    /**
     * @throws AccessDeniedException
     */
    #[Route(path: '/settings/dataset', name: 'settings-dataset', methods: ['GET'])]
    public function datasetAction(#[CurrentUser] Account $account, Request $request): Response
    {
        $dataset = $this->datasetRepository
            ->findAllFor($account);
        $missingKeys = array_column(DatasetKey::cases(), 'value', 'value');
        $numberOfExistingKeys = count($dataset);

        foreach ($dataset as $datasetObject) {
            unset($missingKeys[$datasetObject->getKeyId()]);
        }

        foreach ($missingKeys as $key) {
            $dataset[] = new Dataset()->setActive(false)->setKeyId($key)->setAccount($account);
        }

        $form = $this->createForm(DatasetCollectionType::class, [
            'datasets' => $dataset,
        ], [
            'action' => $this->generateUrl('settings-dataset'),
        ]);
        $form->handleRequest($request);

        $columns = [];
        foreach ($dataset as $datasetObject) {
            $keyId = $datasetObject->getKeyId();
            $columns[$keyId] = DatasetKey::from($keyId)->column($this->translator);
        }

        return $this->render('settings/dataset.html.twig', [
            'form' => $form->createView(),
            'columns' => $columns,
            'missing_keys' => $missingKeys,
            'default_configuration' => DatasetConfiguration::fromRows([], $this->translator)->data(),
            'number_of_existing_keys' => $numberOfExistingKeys,
            'context' => new DatasetContext(
                $this->getExampleTraining($account),
                $this->translator,
                new DbalDatasetMetadata($this->connection, $account->requireId(), $this->databasePrefix),
                configuration: $this->configurationManager->getList($account)
            ),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function getExampleTraining(Account $account): array
    {
        $configuration = $this->configurationManager
            ->getList($account);

        $timestamp = $this->clock->now()->getTimestamp();

        return [
            'id' => 0,
            'sportid' => $configuration->getGeneral()
                ->getRunningSport(),
            'typeid' => 0,
            'time' => $timestamp,
            'created' => $timestamp,
            'edited' => $timestamp,
            'is_public' => 1,
            'is_track' => 1,
            'distance' => 10,
            's' => 51 * 60 + 27,
            'elevation' => 57,
            'climb_score' => 1.3,
            'percentage_hilly' => 0.68,
            'kcal' => 691,
            'pulse_avg' => 186,
            'pulse_max' => 193,
            'vo2max_with_elevation' => $configuration->getData()
                ->getCurrentVO2maxShape() + 1,
            'vo2max' => $configuration->getData()
                ->getCurrentVO2maxShape() + 2,
            'use_vo2max' => 0,
            'fit_vo2max_estimate' => round($configuration->getData()->getVO2maxShape()),
            'fit_recovery_time' => 800,
            'fit_hrv_analysis' => 800,
            'fit_training_effect' => 3.1,
            'fit_anaerobic_training_effect' => 3.1,
            'fit_performance_condition' => 101,
            'fit_performance_condition_end' => 96,
            'jd_intensity' => 27,
            'rpe' => 7,
            'trimp' => 121,
            'cadence' => 90,
            'stride_length' => 108,
            'groundcontact' => 220,
            'vertical_oscillation' => 76,
            'power' => 520,
            'temperature' => 17,
            'wind_speed' => 27,
            'wind_deg' => 219,
            'pressure' => 1025,
            'humidity' => 63,
            'weatherid' => 5,
            'splits' => '5|26:51-5|24:36',
            'comment' => str_replace(' ', '&nbsp;', $this->translator->trans('Test activity')),
            'partner' => 'Peter',
            'notes' => str_replace(' ', '&nbsp;', $this->translator->trans('Great run!')),
            'accountid' => $account->getId(),
            'creator' => '',
            'creator_details' => '',
            'activity_id' => '',
            'elevation_corrected' => 1,
            'swolf' => 29,
            'total_strokes' => 1250,
            'vertical_ratio' => 79,
            'groundcontact_balance' => 4980,
            'avg_impact_gs_left' => 10.3,
            'avg_impact_gs_right' => 10.7,
            'avg_braking_gs_left' => 9.8,
            'avg_braking_gs_right' => 9.6,
            'avg_footstrike_type_left' => 12,
            'avg_footstrike_type_right' => 13,
            'avg_pronation_excursion_left' => -9.4,
            'avg_pronation_excursion_right' => -15.0,
            'pulse_avg_active' => 156,
            'total_cycles' => 203,
            'fit_load_peak' => 78,
            'fit_training_effect_benefit' => 1, // #TSC Recovery
            'with_goal' => '1',
            Tags::CONCAT_TAGIDS_KEY => $this->exampleTagID($account),
            AbstractEquipment::CONCAT_EQUIPMENT_KEY => $this->exampleEquipmentIDs($account),
        ];
    }

    protected function exampleTagID(Account $account): string
    {
        $tag = $this->tagRepository
            ->findBy([
                'account' => $account->getId(),
            ], null, 1);

        if ($tag !== []) {
            return (string) $tag[0]->getId();
        }

        return '';
    }

    protected function exampleEquipmentIDs(Account $account): string
    {
        $ids = [];
        $equipment = $this->equipmentRepository
            ->findBy([
                'account' => $account->getId(),
            ], null, 2);

        foreach ($equipment as $element) {
            $ids[] = $element->getId();
        }

        return implode(',', $ids);
    }
}

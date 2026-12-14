<?php

namespace Runalyze\Bundle\CoreBundle\Controller;

use ConfigTabGeneral;
use ConfigTabs;
use Frontend;
use Runalyze\Bundle\CoreBundle\Component\Search\SearchFormOptions;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Plugin;
use Runalyze\Bundle\CoreBundle\Services\Activity\SharedActivityUrlGenerator;
use Runalyze\Bundle\CoreBundle\Services\AjaxLoginResponseFactory;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationUpdater;
use Runalyze\Bundle\CoreBundle\Services\Configuration\SettingsTabsRenderer;
use Runalyze\Bundle\CoreBundle\Services\Dashboard\DataBrowserFactory;
use Runalyze\Bundle\CoreBundle\Services\LegacyContentResponseFactory;
use Runalyze\Bundle\CoreBundle\Services\PluginInstallationManager;
use Runalyze\Bundle\CoreBundle\Services\PluginSettingsProvider;
use Runalyze\Bundle\CoreBundle\Services\ReloadCommand;
use Runalyze\Bundle\CoreBundle\Services\ReloadFlag;
use Runalyze\Bundle\CoreBundle\Services\SumPlotFactory;
use Runalyze\Configuration\Category\ActivityForm;
use Runalyze\Configuration\Category\ActivityView;
use Runalyze\Configuration\Category\Design;
use Runalyze\Configuration\Category\General;
use Runalyze\Parameter\Application\DataBrowserMode;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Component\Validator\Constraints\Range;
use Symfony\Component\Validator\Constraints\Regex;
use Symfony\Contracts\Translation\TranslatorInterface;
use Throwable;

class CallController extends AbstractController
{
    use AppServiceSubscriberTrait;

    public function __construct(
        private TokenStorageInterface $tokenStorage,
        private ParameterBagInterface $parameterBag,
        private PluginInstallationManager $pluginInstallationManager,
        private PluginSettingsProvider $pluginSettingsProvider,
        private LegacyContentResponseFactory $legacyContentResponseFactory,
        private readonly TranslatorInterface $translator
    ) {}

    /**
     * @throws Throwable if the data browser throws
     */
    #[Route(path: '/call/call.DataBrowser.display.php', methods: ['GET'])]
    #[Route(path: 'databrowser', name: 'databrowser', methods: ['GET'])]
    public function dataBrowserAction(
        Request $request,
        SharedActivityUrlGenerator $sharedActivityUrls,
        DataBrowserFactory $dataBrowserFactory,
        ?Account $account = null
    ): Response {
        $this->denyAccessUnlessGranted('ROLE_USER');
        if (! $account instanceof Account || $account->getId() === null) {
            throw $this->createAccessDeniedException();
        }

        new Frontend($this->tokenStorage, $this->parameterBag, translator: $this->translator);

        $dataBrowserContent = $this->renderView('my/data_browser.html.twig', $dataBrowserFactory->create($account, $request->query->all())->templateData($sharedActivityUrls));

        return $this->legacyContentResponseFactory->create($dataBrowserContent, $request);
    }

    /**
     * @throws Throwable if the legacy config tabs throw
     */
    #[Route(path: '/settings', name: 'settings', methods: ['GET', 'POST'])]
    public function windowConfigAction(
        Request $request,
        SearchFormOptions $formOptions,
        SettingsTabsRenderer $settingsTabsRenderer,
        ConfigurationManager $configurationManager,
        ConfigurationUpdater $configurationUpdater,
        FormFactoryInterface $formFactory,
        CsrfTokenManagerInterface $csrfTokenManager
    ): Response {
        $this->denyAccessUnlessGranted('ROLE_USER');
        $account = $this->getUser();
        if (! $account instanceof Account || $account->getId() === null) {
            throw $this->createAccessDeniedException();
        }

        $key = (string) ($request->query->get('key') ?? $request->request->get('key') ?? '');
        $form = ($request->query->get('form') ?? $request->request->get('form')) === 'true';
        $external = ($request->query->get('external') ?? $request->request->get('external')) === 'true';
        $submitted = $request->isMethod('POST') && $form;
        $showContainer = $key === '' || $form || $external;

        $postData = $request->request->all();

        if ($key === 'config_tab_plugins') {
            $reloadFlag = ReloadFlag::NONE;
            if ($submitted) {
                $this->validateSettingsSubmission($postData);
                $settings = $this->parsePluginSettingsSubmission($postData, $formFactory);
                $reloadFlag = $this->pluginInstallationManager->updateInstalledPluginSettings($settings) ? ReloadFlag::ALL : ReloadFlag::NONE;
            }

            return $this->legacyContentResponseFactory->create($this->renderView('settings/plugins/tab.html.twig', [
                'submitted' => $submitted,
                'show_container' => $showContainer,
                'reload_command' => ReloadCommand::render($reloadFlag),
                'csrf_token' => $csrfTokenManager->getToken('plugin_settings')->getValue(),
                'panels' => $this->pluginSettingsProvider->getInstalledPluginAdminEntries(Plugin::TYPE_PANEL),
                'statistics' => $this->pluginSettingsProvider->getInstalledPluginAdminEntries(Plugin::TYPE_STAT),
                'available_plugins' => $this->pluginSettingsProvider->getAvailablePluginAdminEntries(),
                'panel_type' => Plugin::TYPE_PANEL,
                'active_state' => Plugin::STATE_ACTIVE,
                'hidden_state' => Plugin::STATE_HIDDEN,
                'inactive_state' => Plugin::STATE_INACTIVE,
            ]), $request);
        }

        $generalTab = $key === '' || $key === 'config_tab_general';
        $sportOptions = $generalTab ? $formOptions->sportsForAccount($account->getId()) : [];
        if ($submitted && $generalTab) {
            $this->validateSettingsSubmission($postData);
            $token = $postData['_token'] ?? null;
            if (! is_string($token) || ! $csrfTokenManager->isTokenValid(new CsrfToken('general_settings', $token))) {
                throw new BadRequestHttpException('Invalid general settings CSRF token.');
            }
            $this->validateGeneralSettings($postData, $sportOptions, $formFactory);
        }

        $generalToken = $generalTab ? $csrfTokenManager->getToken('general_settings')->getValue() : null;

        new Frontend($this->tokenStorage, $this->parameterBag, translator: $this->translator);

        $legacyContent = ConfigTabs::withMessageScope(function () use ($key, $submitted, $showContainer, $account, $sportOptions, $settingsTabsRenderer, $postData, $configurationManager, $configurationUpdater, $generalToken): string {
            $tab = match ($key) {
                '', 'config_tab_general' => new ConfigTabGeneral(
                    $this->translator,
                    $sportOptions,
                    $configurationManager->getList($account),
                    static function (string $category, string $key, string $value) use ($configurationUpdater, $account): void {
                        $configurationUpdater->updateInCategoryConfiguration($account, $category, $key, $value);
                    },
                    $generalToken
                ),
                default => null,
            };

            return $settingsTabsRenderer->render($tab, $submitted, $showContainer, $postData, ConfigTabs::messages(...))
                . '<template data-runalyze-command="reset-overlay-classes"></template>';
        });

        return $this->legacyContentResponseFactory->create($legacyContent, $request);
    }

    /**
     * @param array<string, mixed> $postData
     *
     * @throws BadRequestHttpException
     */
    private function validateSettingsSubmission(array $postData): void
    {
        if (array_any($postData, static fn (mixed $value): bool => ! is_string($value) && ! is_int($value))) {
            throw new BadRequestHttpException('Settings must contain scalar form values.');
        }
    }

    /**
     * @param array<string, mixed> $postData
     * @param array<int, string> $sportOptions
     *
     * @throws BadRequestHttpException
     */
    private function validateGeneralSettings(array $postData, array $sportOptions, FormFactoryInterface $formFactory): void
    {
        $general = new General($this->translator);
        $activityView = new ActivityView($this->translator);
        $activityForm = new ActivityForm($this->translator);
        $options = [
            'WEEK_START' => $general->weekStart()->options(),
            'DISTANCE_UNIT_SYSTEM' => $general->distanceUnitSystem()->options(),
            'WEIGHT_UNIT' => $general->weightUnit()->options(),
            'ENERGY_UNIT' => $general->energyUnit()->options(),
            'TEMPERATURE_UNIT' => $general->temperatureUnit()->options(),
            'HEART_RATE_UNIT' => $general->heartRateUnit()->options(),
            'MAINSPORT' => $sportOptions,
            'RUNNINGSPORT' => $sportOptions,
            'GMAP_PATH_PRECISION' => $activityView->routePrecision()->options(),
            'GMAP_PATH_BREAK' => $activityView->routeBreak()->options(),
            'TRAINING_PLOT_MODE' => $activityView->plotMode()->options(),
            'TRAINING_PLOT_PRECISION' => $activityView->plotPrecision()->options(),
            'PACE_Y_LIMIT_MIN' => $activityView->paceYaxisMinimum()->options(),
            'PACE_Y_LIMIT_MAX' => $activityView->paceYaxisMaximum()->options(),
            'PACE_Y_AXIS_TYPE' => $activityView->paceAxisType()->options(),
            'TRAINING_DECIMALS' => $activityView->decimalsOptions(),
            'ELEVATION_METHOD' => $activityView->elevationMethod()->options(),
            'TRAINING_CREATE_MODE' => $activityForm->creationMode()->options(),
            'TRAINING_SORT_SPORTS' => $activityForm->orderSports()->options(),
            'TRAINING_SORT_TYPES' => $activityForm->orderTypes()->options(),
            'TRAINING_SORT_SHOES' => $activityForm->orderEquipment()->options(),
            'DB_DISPLAY_MODE' => new DataBrowserMode($this->translator)->options(),
        ];

        $builder = $formFactory->createNamedBuilder('', FormType::class, null, [
            'csrf_protection' => false,
        ]);
        $submitted = [];
        foreach ($options as $key => $choices) {
            if (! isset($postData[$key]) && ! isset($postData[$key . '_sent'])) {
                continue;
            }

            $builder->add($key, ChoiceType::class, [
                'choices' => array_map(strval(...), array_keys($choices)),
                'constraints' => [new NotNull()],
            ]);
            $submitted[$key] = $postData[$key] ?? null;
        }

        $integerMinimums = [
            'ELEVATION_TRESHOLD' => 0,
            'VO2MAX_DAYS' => 1,
            'VO2MAX_CORRECTION_POSITIVE_ELEVATION' => PHP_INT_MIN,
            'VO2MAX_CORRECTION_NEGATIVE_ELEVATION' => PHP_INT_MIN,
            'ATL_DAYS' => 1,
            'CTL_DAYS' => 1,
            'BE_MIN_KM_FOR_LONGJOG' => 0,
            'BE_DAYS_FOR_LONGJOGS' => 1,
            'BE_DAYS_FOR_WEEK_KM' => 1,
            'BE_DAYS_FOR_WEEK_KM_MIN' => 1,
        ];

        foreach ($integerMinimums as $key => $minimum) {
            if (! isset($postData[$key]) && ! isset($postData[$key . '_sent'])) {
                continue;
            }

            $builder->add($key, TextType::class, [
                'trim' => false,
                'constraints' => [
                    new NotBlank(),
                    new Regex('/\A[+-]?[0-9]+\z/'),
                    new Range(min: $minimum, max: PHP_INT_MAX),
                ],
            ]);
            $submitted[$key] = $postData[$key] ?? null;
        }

        $decimalConstraints = [
            'VO2MAX_MANUAL_CORRECTOR' => [new Range(min: 0.5, max: 2.0)],
            'VO2MAX_MANUAL_VALUE' => [new Range(min: 0, max: PHP_FLOAT_MAX)],
            'BE_PERCENTAGE_WEEK_KM' => [new NotBlank(), new Range(min: 0, max: 1)],
        ];

        foreach ($decimalConstraints as $key => $constraints) {
            if (! isset($postData[$key]) && ! isset($postData[$key . '_sent'])) {
                continue;
            }

            $builder->add($key, TextType::class, [
                'trim' => false,
                'constraints' => [new Regex('/\A[+-]?(?:[0-9]+(?:\.[0-9]*)?|\.[0-9]+)(?:[eE][+-]?[0-9]+)?\z/'), ...$constraints],
            ]);
            $submitted[$key] = str_replace(',', '.', (string) ($postData[$key] ?? ''));
        }

        $checkboxes = [
            'TRAINING_MAP_SHOW_FIRST',
            'TRAINING_MAP_ZOOM_ON_SCROLL',
            'TRAINING_PLOT_SMOOTH',
            'TRAINING_PLOT_XAXIS_TIME',
            'TRAINING_PLOT_SPLITS_ZERO',
            'PACE_HIDE_OUTLIERS',
            'SHOW_SECTIONS_FULLHEIGHT',
            'TRAINING_DO_ELEVATION',
            'TRAINING_LOAD_WEATHER',
            'COMPUTE_KCAL',
            'DETECT_PAUSES',
            'IMPORT_MAX_HR_USER',
            'DB_SHOW_DATASET_LABELS',
            'DB_SHOW_CREATELINK_FOR_DAYS',
            'DB_SHOW_ACTIVE_DAYS_ONLY',
            'DB_REVERSE_MODE',
            'VO2MAX_USE_CORRECTION_FOR_ELEVATION',
            'TRIMP_MODEL_IN_PERCENT',
            'TSB_IN_PERCENT',
        ];

        foreach ($checkboxes as $key) {
            if (! isset($postData[$key])) {
                continue;
            }

            $builder->add($key, ChoiceType::class, [
                'choices' => ['on', '1', 'true'],
                'constraints' => [new NotNull()],
            ]);
            $submitted[$key] = $postData[$key];
        }

        if (isset($postData['DESIGN_BG_FILE']) || isset($postData['DESIGN_BG_FILE_sent'])) {
            $builder->add('DESIGN_BG_FILE', ChoiceType::class, [
                'choices' => array_keys(new Design($this->translator)->backgroundOptions()),
                'constraints' => [new NotNull()],
            ]);
            $submitted['DESIGN_BG_FILE'] = $postData['DESIGN_BG_FILE'] ?? null;
        }

        if (isset($postData['PLZ']) || isset($postData['PLZ_sent'])) {
            $builder->add('PLZ', TextType::class, [
                'trim' => false,
                'constraints' => [new Length(max: 255)],
            ]);
            $submitted['PLZ'] = $postData['PLZ'] ?? '';
        }

        $settingKeys = [
            ...array_keys($options),
            ...array_keys($integerMinimums),
            ...array_keys($decimalConstraints),
            ...$checkboxes,
            'DESIGN_BG_FILE',
            'PLZ',
        ];
        $allowedKeys = [
            ...$settingKeys,
            ...array_map(static fn (string $key): string => $key . '_sent', $settingKeys),
            '_token',
            'configTabKey',
            'submit',
            'key',
            'form',
            'external',
        ];
        if (array_diff(array_keys($postData), $allowedKeys) !== []) {
            throw new BadRequestHttpException('Unknown general settings field.');
        }

        $form = $builder->getForm();
        $form->submit($submitted);
        if (! $form->isValid()) {
            throw new BadRequestHttpException('Invalid general settings submission.');
        }
    }

    /**
     * @param array<string, mixed> $postData
     * @return array<int, array{active: int, order: int}>
     * @throws BadRequestHttpException
     */
    private function parsePluginSettingsSubmission(array $postData, FormFactoryInterface $formFactory): array
    {
        $builder = $formFactory->createNamedBuilder('', FormType::class, null, [
            'csrf_protection' => true,
            'csrf_token_id' => 'plugin_settings',
        ]);

        $pluginIds = [];
        foreach ($this->pluginSettingsProvider->getInstalledPluginData() as $plugin) {
            $mode = 'plugin_modus_' . $plugin['id'];
            $order = 'plugin_order_' . $plugin['id'];
            if (! isset($postData[$mode]) && ! isset($postData[$order])) {
                continue;
            }

            $pluginIds[] = $plugin['id'];
            $builder->add($mode, ChoiceType::class, [
                'choices' => [Plugin::STATE_INACTIVE, Plugin::STATE_ACTIVE, Plugin::STATE_HIDDEN],
                'constraints' => [new NotNull()],
            ])->add($order, ChoiceType::class, [
                'choices' => range(1, 255),
                'constraints' => [new NotNull()],
            ]);
        }

        $form = $builder->getForm();
        $form->submit(array_filter($postData, static fn (string $key): bool => $key === '_token' || str_starts_with($key, 'plugin_'), ARRAY_FILTER_USE_KEY));
        if (! $form->isValid()) {
            throw new BadRequestHttpException('Invalid plugin settings submission.');
        }

        $settings = [];
        foreach ($pluginIds as $id) {
            $active = $form->get('plugin_modus_' . $id)->getData();
            $order = $form->get('plugin_order_' . $id)->getData();
            assert(is_int($active) && is_int($order));
            $settings[$id] = [
                'active' => $active,
                'order' => $order,
            ];
        }

        return $settings;
    }

    #[Route(path: '/call/window.plotSumData.php', name: 'runalyze_core_call_windowsplotsumdata', methods: ['GET'])]
    public function windowsPlotSumDataAction(
        Request $request,
        SumPlotFactory $plotFactory,
        ?Account $account = null
    ): Response {
        $this->denyAccessUnlessGranted('ROLE_USER');
        if (! $account instanceof Account || $account->getId() === null) {
            throw $this->createAccessDeniedException();
        }

        new Frontend($this->tokenStorage, $this->parameterBag, translator: $this->translator);

        $plot = $plotFactory->create($account, $request->query, $this->generateUrl('runalyze_core_call_windowsplotsumdata'));

        return $this->legacyContentResponseFactory->create(
            $this->renderView('shared/athlete/plot_sum_data.html.twig', $plot),
            $request
        );
    }

    #[Route(path: '/call/login.php', methods: ['GET', 'POST'])]
    public function loginAction(Request $request, AjaxLoginResponseFactory $ajaxLoginResponseFactory): Response
    {
        return $ajaxLoginResponseFactory->create($request);
    }
}

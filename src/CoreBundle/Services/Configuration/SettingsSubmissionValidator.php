<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services\Configuration;

use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\DataBrowserMode;
use Runalyze\Bundle\CoreBundle\Entity\Plugin;
use Runalyze\Bundle\CoreBundle\Services\PluginSettingsProvider;
use Runalyze\Configuration\Category\ActivityForm;
use Runalyze\Configuration\Category\ActivityView;
use Runalyze\Configuration\Category\Design;
use Runalyze\Configuration\Category\General;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Component\Validator\Constraints\Range;
use Symfony\Component\Validator\Constraints\Regex;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class SettingsSubmissionValidator
{
    public function __construct(
        private FormFactoryInterface $formFactory,
        private TranslatorInterface $translator,
        private CsrfTokenManagerInterface $csrfTokenManager,
        private PluginSettingsProvider $pluginSettingsProvider
    ) {}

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
     * @return array<string, bool|int|float|string|null>
     *
     * @throws BadRequestHttpException
     */
    public function parseGeneralSettingsSubmission(array $postData, array $sportOptions): array
    {
        $this->validateSettingsSubmission($postData);
        $token = $postData['_token'] ?? null;
        if (! is_string($token) || ! $this->csrfTokenManager->isTokenValid(new CsrfToken('general_settings', $token))) {
            throw new BadRequestHttpException('Invalid general settings CSRF token.');
        }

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

        $builder = $this->formFactory->createNamedBuilder('', FormType::class, null, [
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

        $settings = [];
        foreach ($form->all() as $key => $field) {
            $value = $field->getData();
            assert(is_string($value) || is_int($value) || $value === null);

            $settings[$key] = match (true) {
                in_array($key, $checkboxes, true) => true,
                isset($integerMinimums[$key]) => (int) $value,
                $key === 'VO2MAX_MANUAL_CORRECTOR' => $value === null || $value === '' ? null : (float) $value,
                $key === 'BE_PERCENTAGE_WEEK_KM' => (float) $value,
                $key === 'VO2MAX_MANUAL_VALUE' && str_contains((string) ($postData[$key] ?? ''), ',') => str_replace('.', ',', (string) $value),
                default => (string) $value,
            };
        }

        foreach ($checkboxes as $key) {
            if (! isset($settings[$key]) && isset($postData[$key . '_sent'])) {
                $settings[$key] = false;
            }
        }

        return $settings;
    }

    /**
     * @param array<string, mixed> $postData
     * @return array<int, array{active: int, order: int}>
     * @throws BadRequestHttpException
     */
    public function parsePluginSettingsSubmission(array $postData): array
    {
        $this->validateSettingsSubmission($postData);

        $builder = $this->formFactory->createNamedBuilder('', FormType::class, null, [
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
}

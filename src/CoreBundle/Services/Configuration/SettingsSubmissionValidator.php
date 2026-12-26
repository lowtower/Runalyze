<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services\Configuration;

use Runalyze\Bundle\CoreBundle\Component\Configuration\GeneralSettingsForm;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\Boolean;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\Select;
use Runalyze\Bundle\CoreBundle\Component\Configuration\StoredSettings;
use Runalyze\Bundle\CoreBundle\Entity\Plugin;
use Runalyze\Bundle\CoreBundle\Services\PluginSettingsProvider;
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

final readonly class SettingsSubmissionValidator
{
    public function __construct(
        private FormFactoryInterface $formFactory,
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
     * @return array<string, bool|int|float|string|null>
     *
     * @throws BadRequestHttpException
     */
    public function parseGeneralSettingsSubmission(array $postData, GeneralSettingsForm $settingsForm): array
    {
        $this->validateSettingsSubmission($postData);
        $token = $postData['_token'] ?? null;
        if (! is_string($token) || ! $this->csrfTokenManager->isTokenValid(new CsrfToken('general_settings', $token))) {
            throw new BadRequestHttpException('Invalid general settings CSRF token.');
        }

        $options = [];
        $checkboxes = [];
        foreach ($settingsForm->getFields() as $field) {
            if ($field->parameter instanceof Select) {
                $options[$field->name] = $field->parameter->options();
            } elseif ($field->parameter instanceof Boolean) {
                $checkboxes[] = $field->name;
            }
        }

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

        foreach (StoredSettings::INTEGER_LIMITS as $key => $limits) {
            if (! isset($postData[$key]) && ! isset($postData[$key . '_sent'])) {
                continue;
            }

            $builder->add($key, TextType::class, [
                'trim' => false,
                'constraints' => [
                    new NotBlank(),
                    new Regex('/\A[+-]?[0-9]+\z/'),
                    new Range(min: $limits['min'], max: $limits['max']),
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

        if (isset($postData['PLZ']) || isset($postData['PLZ_sent'])) {
            $builder->add('PLZ', TextType::class, [
                'trim' => false,
                'constraints' => [new Length(max: 255)],
            ]);
            $submitted['PLZ'] = $postData['PLZ'] ?? '';
        }

        $settingKeys = [
            ...array_keys($options),
            ...array_keys(StoredSettings::INTEGER_LIMITS),
            ...array_keys($decimalConstraints),
            ...$checkboxes,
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
                isset(StoredSettings::INTEGER_LIMITS[$key]) => (int) $value,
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

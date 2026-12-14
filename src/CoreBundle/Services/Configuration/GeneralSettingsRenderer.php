<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services\Configuration;

use Runalyze\Bundle\CoreBundle\Component\Configuration\GeneralSettingsForm;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Services\ReloadCommand;
use Runalyze\Bundle\CoreBundle\Services\ReloadFlag;
use Throwable;
use Twig\Environment;

final readonly class GeneralSettingsRenderer
{
    public function __construct(
        private Environment $twig,
        private GeneralSettingsUpdater $settingsUpdater
    ) {}

    /**
     * @param array<string, bool|int|float|string|null> $settings
     *
     * @throws Throwable
     */
    public function render(Account $account, ?GeneralSettingsForm $tab, bool $submitted, bool $showContainer, array $settings, ?string $csrfToken): string
    {
        $submitted = $submitted && $tab instanceof GeneralSettingsForm;
        $result = $submitted && $tab instanceof GeneralSettingsForm
            ? $this->settingsUpdater->apply($account, $tab, $settings)
            : [
                'reload_flag' => ReloadFlag::NONE,
                'background' => null,
                'calendar_range' => null,
                'messages' => [],
            ];

        $fieldsets = [];
        if ($tab instanceof GeneralSettingsForm) {
            foreach ($tab->createFieldsets(legacy: false) as $fieldset) {
                $fieldsets[] = $fieldset->templateData();
            }
        }

        return $this->twig->render('settings/general/tab.html.twig', [
            'has_tab' => $tab instanceof GeneralSettingsForm,
            'submitted' => $submitted,
            'show_container' => $showContainer,
            'csrf_token' => $csrfToken,
            'background' => $result['background'],
            'calendar_range' => $result['calendar_range'],
            'messages' => $result['messages'],
            'reload_command' => ReloadCommand::render($result['reload_flag']),
            'fieldsets' => $fieldsets,
        ]);
    }
}

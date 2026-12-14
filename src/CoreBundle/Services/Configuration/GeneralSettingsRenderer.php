<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services\Configuration;

use ConfigTabGeneral;
use ConfigTabs;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Services\LegacyPluginOutputRenderer;
use Runalyze\Bundle\CoreBundle\Services\ReloadCommand;
use Runalyze\Bundle\CoreBundle\Services\ReloadFlag;
use Throwable;
use Twig\Environment;

final readonly class GeneralSettingsRenderer
{
    public function __construct(
        private Environment $twig,
        private LegacyPluginOutputRenderer $legacyOutputRenderer,
        private GeneralSettingsUpdater $settingsUpdater
    ) {}

    /**
     * @param array<string, bool|int|float|string|null> $settings
     *
     * @throws Throwable
     */
    public function render(Account $account, ?ConfigTabGeneral $tab, bool $submitted, bool $showContainer, array $settings, ?string $csrfToken): string
    {
        $submitted = $submitted && $tab instanceof ConfigTabGeneral;
        $reloadFlag = ReloadFlag::NONE;
        $callbackCommands = '';
        if ($submitted && $tab instanceof ConfigTabGeneral) {
            $callbackCommands = (string) $this->legacyOutputRenderer->render(function () use ($account, $tab, $settings, &$reloadFlag): void {
                $reloadFlag = $this->settingsUpdater->apply($account, $tab, $settings);
            })->getContent();
        }

        $fieldsets = [];
        if ($tab instanceof ConfigTabGeneral) {
            foreach ($tab->createFieldsets(legacy: false) as $fieldset) {
                $fieldsets[] = $fieldset->templateData();
            }
        }

        return $this->twig->render('settings/general/tab.html.twig', [
            'has_tab' => $tab instanceof ConfigTabGeneral,
            'submitted' => $submitted,
            'show_container' => $showContainer,
            'csrf_token' => $csrfToken,
            'callback_commands' => $callbackCommands,
            'messages' => ConfigTabs::messages(),
            'reload_command' => ReloadCommand::render($reloadFlag),
            'fieldsets' => $fieldsets,
        ]);
    }
}

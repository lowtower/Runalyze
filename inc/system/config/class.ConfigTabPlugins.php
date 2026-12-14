<?php

declare(strict_types=1);

use Runalyze\Bundle\CoreBundle\Entity\Plugin as PluginInstallation;
use Runalyze\Bundle\CoreBundle\Services\PluginInstallationManager;
use Runalyze\Bundle\CoreBundle\Services\PluginSettingsProvider;
use Runalyze\Bundle\CoreBundle\Services\ReloadFlag;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * This file contains class::ConfigTabPlugins
 * @package Runalyze\System\Config
 */
/**
 * @author Hannes Christiansen
 * @package Runalyze\System\Config
 */
class ConfigTabPlugins extends ConfigTab
{
    private readonly TranslatorInterface $translator;

    public function __construct(
        private readonly PluginInstallationManager $pluginInstallationManager,
        private readonly PluginSettingsProvider $pluginSettingsProvider,
        private readonly Environment $twig,
        private readonly string $csrfToken,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        parent::__construct($this->translator);
    }

    /**
     * Set key and title for form
     */
    protected function setKeyAndTitle()
    {
        $this->key = 'config_tab_plugins';
        $this->title = $this->translator->trans('Plugins');
    }

    /**
     * Get URL
     */
    public static function getExternalUrl(): string
    {
        return ConfigTabs::$CONFIG_URL . '?key=config_tab_plugins&external=true';
    }

    /**
     * Set all fieldsets and fields
     */
    public function setFieldsetsAndFields(): void
    {
        $Panels = new FormularFieldset($this->translator->trans('Panels'));
        $Panels->addInfo($this->translator->trans('Panels are small statistics always shown on the right side.'));
        $Panels->setHtmlCode($this->getCodeFor(PluginInstallation::TYPE_PANEL));
        $Panels->setCollapsed();

        $Stats = new FormularFieldset($this->translator->trans('Statistics'));
        $Stats->addInfo($this->translator->trans('Normal statistics are shown below the activitiy log.'));
        $Stats->setHtmlCode($this->getCodeFor(PluginInstallation::TYPE_STAT));

        $Install = new FormularFieldset($this->translator->trans('Install a new plugin'));
        $Install->addInfo($this->translator->trans('New plugins can be installed here.'));
        $Install->setHtmlCode($this->getCodeForInstall());
        $Install->setCollapsed();

        $this->Formular->addFieldset($Panels);
        $this->Formular->addFieldset($Stats);
        $this->Formular->addFieldset($Install);
        $this->Formular->allowOnlyOneOpenedFieldset();
        $this->Formular->addHiddenValue('_token', $this->csrfToken);
    }

    private function getCodeFor(string $PluginType): string
    {
        return $this->twig->render('settings/plugins/installed.html.twig', [
            'plugins' => $this->pluginSettingsProvider->getInstalledPluginAdminEntries($PluginType),
            'is_panel' => $PluginType === PluginInstallation::TYPE_PANEL,
            'active_state' => PluginInstallation::STATE_ACTIVE,
            'hidden_state' => PluginInstallation::STATE_HIDDEN,
            'inactive_state' => PluginInstallation::STATE_INACTIVE,
        ]);
    }

    private function getCodeForInstall(): string
    {
        return $this->twig->render('settings/plugins/available.html.twig', [
            'plugins' => $this->pluginSettingsProvider->getAvailablePluginAdminEntries(),
            'panel_type' => PluginInstallation::TYPE_PANEL,
        ]);
    }

    /**
     * @param array<string, mixed>|null $postData
     */
    public function parsePostData(?array $postData = null): int
    {
        $postData ??= $_POST;
        $settings = [];

        foreach ($this->pluginSettingsProvider->getInstalledPluginData() as $Plugin) {
            $id = $Plugin['id'];

            if (isset($postData['plugin_modus_' . $id]) && isset($postData['plugin_order_' . $id])) {
                $settings[(int) $id] = [
                    'active' => (int) $postData['plugin_modus_' . $id],
                    'order' => (int) $postData['plugin_order_' . $id],
                ];
            }
        }

        return $this->pluginInstallationManager->updateInstalledPluginSettings($settings) ? ReloadFlag::ALL : ReloadFlag::NONE;
    }
}

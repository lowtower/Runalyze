<?php

namespace Runalyze\Bundle\CoreBundle\Controller;

use InvalidArgumentException;
use Runalyze\Bundle\CoreBundle\Component\Html\ActionIcon;
use Runalyze\Bundle\CoreBundle\Component\Html\MessageRenderer;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Plugin as PluginInstallation;
use Runalyze\Bundle\CoreBundle\Plugin\Panel\PanelConfigurationInterface;
use Runalyze\Bundle\CoreBundle\Plugin\Panel\PanelRegistry;
use Runalyze\Bundle\CoreBundle\Plugin\Statistics\StatisticsConfigurationInterface;
use Runalyze\Bundle\CoreBundle\Plugin\Statistics\StatisticsInterface;
use Runalyze\Bundle\CoreBundle\Plugin\Statistics\StatisticsRegistry;
use Runalyze\Bundle\CoreBundle\Services\LegacyContentResponseFactory;
use Runalyze\Bundle\CoreBundle\Services\LegacyPluginOutputRenderer;
use Runalyze\Bundle\CoreBundle\Services\PluginDiscovery;
use Runalyze\Bundle\CoreBundle\Services\PluginInstallationManager;
use Runalyze\Bundle\CoreBundle\Services\PluginSettingsProvider;
use Runalyze\Bundle\CoreBundle\Services\ReloadCommand;
use Runalyze\Bundle\CoreBundle\Services\ReloadFlag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;
use Throwable;

#[IsGranted('ROLE_USER')]
class PluginController extends AbstractPluginsAwareController
{
    public function __construct(
        PluginInstallationManager $pluginInstallationManager,
        private readonly LegacyContentResponseFactory $legacyContentResponseFactory,
        PluginSettingsProvider $pluginSettingsProvider,
        PanelRegistry $panelRegistry,
        StatisticsRegistry $statisticsRegistry,
        TranslatorInterface $translator
    ) {
        parent::__construct($pluginInstallationManager, $pluginSettingsProvider, $panelRegistry, $statisticsRegistry, $translator);
    }

    /**
     * @throws AccessDeniedException if the CSRF token is invalid
     * @throws NotFoundHttpException if "key" does not match an installable plugin
     * @throws Throwable if plugin installation throws
     */
    #[Route(path: '/call/call.Plugin.install.php', methods: ['POST'])]
    public function pluginInstallAction(Request $request, PluginDiscovery $pluginDiscovery, LegacyPluginOutputRenderer $outputRenderer): Response
    {
        $this->checkWriteToken($request);

        $legacyContent = $outputRenderer->render(function () use ($request, $pluginDiscovery): void {
            $pluginKey = $request->query->get('key');

            $availablePluginKeys = $pluginDiscovery->findAvailablePluginKeys();
            $installedPluginKeys = $this->pluginInstallationManager->getInstalledPluginKeys();
            $installableKeys = array_diff($availablePluginKeys, $installedPluginKeys);

            if (! is_string($pluginKey) || ! in_array($pluginKey, $installableKeys, true)) {
                throw $this->createNotFoundException('Unknown or already installed plugin.');
            }

            echo '<h1>' . $this->translator->trans('Install') . ' ' . $pluginKey . '</h1>';

            if ($this->pluginInstallationManager->install($pluginKey)) {
                echo MessageRenderer::okay($this->translator->trans('The plugin has been successfully installed.'));

                if ($this->panelRegistry->find($pluginKey) instanceof PanelConfigurationInterface
                    || $this->statisticsRegistry->find($pluginKey) instanceof StatisticsConfigurationInterface
                ) {
                    $installations = $this->pluginSettingsProvider->getInstalledPluginData();

                    foreach ($installations as $installationData) {
                        if ($installationData['key'] === $pluginKey) {
                            echo '<ul class="blocklist"><li>';
                            echo '<a data-size="small" class="window" href="call/call.Plugin.config.php?id=' . $installationData['id'] . '">'
                                . ActionIcon::CONFIGURE . ' ' . $this->translator->trans('Configuration') . '</a>';
                            echo '</li></ul>';

                            break;
                        }
                    }
                }

                echo ReloadCommand::render(ReloadFlag::ALL);
            } else {
                echo MessageRenderer::error($this->translator->trans('There was a problem, the plugin could not be installed.'));
            }

            echo '<ul class="blocklist"><li>';
            echo '<a class="window" href="settings?key=config_tab_plugins&amp;external=true">' . ActionIcon::TABLE . ' ' . $this->translator->trans('back to list') . '</a>';
            echo '</li></ul>';
        })->getContent();

        return $this->legacyContentResponseFactory->create((string) $legacyContent, $request);
    }

    /**
     * @throws Throwable if a plugin throws
     */
    #[Route(path: '/my/plugin/{id}', name: 'plugin-display', requirements: [
        'id' => '\d+',
    ], methods: ['GET', 'POST'])]
    public function pluginDisplayAction(int $id, Request $request, #[CurrentUser] Account $account): Response
    {
        return $this->legacyContentResponseFactory->create(
            (string) $this->getResponseFor($id, $request, $account)->getContent(),
            $request
        );
    }

    /**
     * @throws AccessDeniedException if the CSRF token is invalid
     * @throws BadRequestHttpException if the activation state is invalid
     * @throws Throwable if a plugin configuration handler throws
     */
    #[Route(path: '/call/call.Plugin.config.php', name: 'plugin-config', methods: ['GET', 'POST'])]
    public function pluginConfigAction(Request $request, #[CurrentUser] Account $account): Response
    {
        $id = $request->query->get('id');
        $active = null;

        if ($request->isMethod('POST')) {
            $this->checkWriteToken($request);
            $active = $request->query->has('active') ? $request->query->getString('active') : null;
        }

        if (is_scalar($id) && ctype_digit((string) $id)) {
            $installation = $this->pluginInstallationManager->getInstallationForAccount($account, (int) $id);

            if ($installation instanceof PluginInstallation && $installation->isStatistic()) {
                $statistic = $this->statisticsRegistry->find($installation->getKey());

                if ($statistic instanceof StatisticsInterface) {
                    return $this->getStatisticsConfigurationResponse($request, $account, $installation, $statistic, $active);
                }
            }

            if ($installation instanceof PluginInstallation && $installation->isPanel()
                && $this->panelRegistry->has($installation->getKey())
            ) {
                $panel = $this->panelRegistry->get($installation->getKey());

                if ($panel instanceof PanelConfigurationInterface) {
                    $reloadRequired = false;

                    if ($active !== null) {
                        if (! ctype_digit($active)) {
                            throw new BadRequestHttpException('Invalid plugin activation state.');
                        }

                        try {
                            $reloadRequired = $this->pluginInstallationManager->setInstalledPluginActive(
                                (int) $id,
                                (int) $active
                            );
                        } catch (InvalidArgumentException $exception) {
                            throw new BadRequestHttpException('Invalid plugin activation state.', $exception);
                        }
                    }

                    if ($request->isMethod('POST') && $request->request->get('edit') === 'true') {
                        $panel->updateConfiguration($account, $installation, $request->request->all());
                        $reloadRequired = true;
                    }

                    $content = $this->renderView($panel->getConfigurationTemplate(), [
                        'plugin_id' => $installation->getId(),
                        'config_data' => $panel->getConfigurationData($account, $installation),
                    ]);

                    if ($reloadRequired) {
                        $content .= ReloadCommand::render(ReloadFlag::PLUGINS, (int) $id);
                    }

                    return $this->legacyContentResponseFactory->create($content, $request);
                }

                return $this->legacyContentResponseFactory->create(
                    MessageRenderer::info($this->translator->trans('This plugin has no configurable options.')),
                    $request
                );
            }
        }

        return $this->legacyContentResponseFactory->create('<em>' . $this->translator->trans('Something went wrong ...') . '</em>', $request);
    }

    private function getStatisticsConfigurationResponse(
        Request $request,
        Account $account,
        PluginInstallation $installation,
        StatisticsInterface $statistic,
        ?string $active
    ): Response {
        $id = $installation->getId();
        assert($id !== null);

        if ($active !== null) {
            if (! ctype_digit($active)) {
                throw new BadRequestHttpException('Invalid plugin activation state.');
            }

            try {
                $this->pluginInstallationManager->setInstalledPluginActive($id, (int) $active);
            } catch (InvalidArgumentException $exception) {
                throw new BadRequestHttpException('Invalid plugin activation state.', $exception);
            }
        }

        $template = 'my/statistics/configuration.html.twig';
        $view = [
            'plugin_id' => $id,
            'name' => $statistic->getName(),
            'description' => $statistic->getDescription($account),
            'inactive' => $installation->isInactive(),
        ];
        $reloadFlag = $active !== null ? ReloadFlag::ALL : ReloadFlag::NONE;

        if ($statistic instanceof StatisticsConfigurationInterface) {
            if ($request->isMethod('POST') && $request->request->get('edit') === 'true') {
                $statistic->updateConfiguration($account, $installation, $request->request->all());
                $reloadFlag = ReloadFlag::combine($reloadFlag, ReloadFlag::PLUGINS);
            }

            $template = $statistic->getConfigurationTemplate();
            $view['config_data'] = $statistic->getConfigurationData($account, $installation);
        }

        $content = $this->renderView($template, $view);

        $content .= ReloadCommand::render($reloadFlag, $id);

        return $this->legacyContentResponseFactory->create($content, $request);
    }
}

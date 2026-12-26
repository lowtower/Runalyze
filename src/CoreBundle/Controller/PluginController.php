<?php

namespace Runalyze\Bundle\CoreBundle\Controller;

use InvalidArgumentException;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Plugin as PluginInstallation;
use Runalyze\Bundle\CoreBundle\Plugin\Panel\PanelConfigurationInterface;
use Runalyze\Bundle\CoreBundle\Plugin\Panel\PanelRegistry;
use Runalyze\Bundle\CoreBundle\Plugin\Statistics\StatisticsConfigurationInterface;
use Runalyze\Bundle\CoreBundle\Plugin\Statistics\StatisticsInterface;
use Runalyze\Bundle\CoreBundle\Plugin\Statistics\StatisticsRegistry;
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
    public function pluginInstallAction(Request $request, PluginDiscovery $pluginDiscovery): Response
    {
        $this->checkWriteToken($request);

        $pluginKey = $request->query->get('key');
        $installableKeys = array_diff($pluginDiscovery->findAvailablePluginKeys(), $this->pluginInstallationManager->getInstalledPluginKeys());

        if (! is_string($pluginKey) || ! in_array($pluginKey, $installableKeys, true)) {
            throw $this->createNotFoundException('Unknown or already installed plugin.');
        }

        $installed = $this->pluginInstallationManager->install($pluginKey);

        return $this->render('settings/plugins/installation.html.twig', [
            'plugin_key' => $pluginKey,
            'installed' => $installed,
            'configurable_plugin_id' => $installed ? $this->findConfigurablePluginId($pluginKey) : null,
            'reload_command' => ReloadCommand::render(ReloadFlag::ALL),
        ]);
    }

    private function findConfigurablePluginId(string $pluginKey): ?int
    {
        if (! $this->panelRegistry->find($pluginKey) instanceof PanelConfigurationInterface
            && ! $this->statisticsRegistry->find($pluginKey) instanceof StatisticsConfigurationInterface
        ) {
            return null;
        }

        return array_column($this->pluginSettingsProvider->getInstalledPluginData(), 'id', 'key')[$pluginKey] ?? null;
    }

    /**
     * @throws Throwable if a plugin throws
     */
    #[Route(path: '/my/plugin/{id}', name: 'plugin-display', requirements: [
        'id' => '\d+',
    ], methods: ['GET', 'POST'])]
    public function pluginDisplayAction(int $id, Request $request, #[CurrentUser] Account $account): Response
    {
        return $this->getResponseFor($id, $request, $account);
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

                    return $this->render($panel->getConfigurationTemplate(), [
                        'plugin_id' => $installation->getId(),
                        'inactive' => $installation->isInactive(),
                        'config_data' => $panel->getConfigurationData($account, $installation),
                        'reload_command' => ReloadCommand::render($reloadRequired ? ReloadFlag::PLUGINS : ReloadFlag::NONE, (int) $id),
                    ]);
                }

                return $this->render('my/plugin_message.html.twig', [
                    'type' => 'info',
                    'message' => $this->translator->trans('This plugin has no configurable options.'),
                ]);
            }
        }

        return $this->render('my/plugin_message.html.twig', [
            'type' => 'error',
            'message' => $this->translator->trans('Something went wrong ...'),
        ]);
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

        $view['reload_command'] = ReloadCommand::render($reloadFlag, $id);

        return $this->render($template, $view);
    }
}

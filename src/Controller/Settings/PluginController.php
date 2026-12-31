<?php

namespace App\Controller\Settings;

use App\Controller\AbstractPluginsAwareController;
use App\Entity\Account;
use App\Entity\Plugin as PluginInstallation;
use App\Plugin\Panel\PanelConfigurationInterface;
use App\Plugin\Panel\PanelRegistry;
use App\Plugin\Statistics\StatisticsConfigurationInterface;
use App\Plugin\Statistics\StatisticsInterface;
use App\Plugin\Statistics\StatisticsRegistry;
use App\Services\Configuration\SettingsSubmissionValidator;
use App\Services\PluginDiscovery;
use App\Services\PluginInstallationManager;
use App\Services\PluginSettingsProvider;
use App\Services\ReloadCommand;
use App\Services\ReloadFlag;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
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

    #[Route(path: '/settings/plugins', name: 'settings-plugins', methods: ['GET', 'POST'])]
    public function overviewAction(
        Request $request,
        SettingsSubmissionValidator $settingsSubmissionValidator,
        CsrfTokenManagerInterface $csrfTokenManager
    ): Response {
        $submitted = $request->isMethod('POST');
        $reloadFlag = ReloadFlag::NONE;
        if ($submitted) {
            $settings = $settingsSubmissionValidator->parsePluginSettingsSubmission($request->request->all());
            $reloadFlag = $this->pluginInstallationManager->updateInstalledPluginSettings($settings) ? ReloadFlag::ALL : ReloadFlag::NONE;

            if (! $request->isXmlHttpRequest()) {
                $this->addSavedFlash();

                return $this->redirectToRoute('settings-plugins', status: Response::HTTP_SEE_OTHER);
            }
        }

        return $this->render('settings/plugins/tab.html.twig', [
            'submitted' => $submitted,
            'reload_command' => ReloadCommand::render($reloadFlag),
            'csrf_token' => $csrfTokenManager->getToken('plugin_settings')->getValue(),
            'panels' => $this->pluginSettingsProvider->getInstalledPluginAdminEntries(PluginInstallation::TYPE_PANEL),
            'statistics' => $this->pluginSettingsProvider->getInstalledPluginAdminEntries(PluginInstallation::TYPE_STAT),
            'available_plugins' => $this->pluginSettingsProvider->getAvailablePluginAdminEntries(),
            'panel_type' => PluginInstallation::TYPE_PANEL,
            'active_state' => PluginInstallation::STATE_ACTIVE,
            'hidden_state' => PluginInstallation::STATE_HIDDEN,
            'inactive_state' => PluginInstallation::STATE_INACTIVE,
        ]);
    }

    /**
     * @throws AccessDeniedException if the CSRF token is invalid
     * @throws NotFoundHttpException if "key" does not match an installable plugin
     * @throws Throwable if plugin installation throws
     */
    #[Route(path: '/settings/plugins/install', name: 'plugin-install', methods: ['POST'])]
    public function pluginInstallAction(Request $request, PluginDiscovery $pluginDiscovery): Response
    {
        $this->checkWriteToken($request);

        $pluginKey = $request->query->get('key');
        $installableKeys = array_diff($pluginDiscovery->findAvailablePluginKeys(), $this->pluginInstallationManager->getInstalledPluginKeys());

        if (! is_string($pluginKey) || ! in_array($pluginKey, $installableKeys, true)) {
            throw $this->createNotFoundException('Unknown or already installed plugin.');
        }

        $installed = $this->pluginInstallationManager->install($pluginKey);
        $configurablePluginId = $installed ? $this->findConfigurablePluginId($pluginKey) : null;

        if (! $request->isXmlHttpRequest()) {
            $this->addFlash(
                $installed ? 'success' : 'error',
                $this->translator->trans($installed ? 'The plugin has been successfully installed.' : 'There was a problem, the plugin could not be installed.')
            );

            return $configurablePluginId !== null
                ? $this->redirectToConfiguration($configurablePluginId)
                : $this->redirectToRoute('settings-plugins', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render('settings/plugins/installation.html.twig', [
            'plugin_key' => $pluginKey,
            'installed' => $installed,
            'configurable_plugin_id' => $configurablePluginId,
            'reload_command' => ReloadCommand::render(ReloadFlag::ALL),
        ]);
    }

    private function redirectToConfiguration(int $pluginId): Response
    {
        return $this->redirectToRoute('plugin-config', [
            'id' => $pluginId,
        ], Response::HTTP_SEE_OTHER);
    }

    private function addSavedFlash(): void
    {
        $this->addFlash('success', $this->translator->trans('The settings have been saved.'));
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
     * @throws AccessDeniedException if the CSRF token is invalid
     * @throws BadRequestHttpException if the activation state is invalid
     * @throws Throwable if a plugin configuration handler throws
     */
    #[Route(path: '/settings/plugins/config', name: 'plugin-config', methods: ['GET', 'POST'])]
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

                    if ($request->isMethod('POST') && ! $request->isXmlHttpRequest()) {
                        $this->addSavedFlash();

                        return $this->redirectToConfiguration((int) $id);
                    }

                    return $this->render($panel->getConfigurationTemplate(), [
                        'plugin_id' => $installation->getId(),
                        'inactive' => $installation->isInactive(),
                        'config_data' => $panel->getConfigurationData($account, $installation),
                        'reload_command' => ReloadCommand::render($reloadRequired ? ReloadFlag::PLUGINS : ReloadFlag::NONE, (int) $id),
                    ]);
                }

                return $this->render('plugins/message.html.twig', [
                    'type' => 'info',
                    'message' => $this->translator->trans('This plugin has no configurable options.'),
                ]);
            }
        }

        return $this->render('plugins/message.html.twig', [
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

        $template = 'settings/plugins/configuration.html.twig';
        $view = [
            'plugin_id' => $id,
            'name' => $statistic->getName(),
            'description' => $statistic->getDescription($account),
            'inactive' => $installation->isInactive(),
        ];
        $reloadFlag = $active !== null ? ReloadFlag::ALL : ReloadFlag::NONE;

        if ($statistic instanceof StatisticsConfigurationInterface
            && $request->isMethod('POST') && $request->request->get('edit') === 'true'
        ) {
            $statistic->updateConfiguration($account, $installation, $request->request->all());
            $reloadFlag = ReloadFlag::combine($reloadFlag, ReloadFlag::PLUGINS);
        }

        if ($request->isMethod('POST') && ! $request->isXmlHttpRequest()) {
            $this->addSavedFlash();

            return $this->redirectToConfiguration($id);
        }

        if ($statistic instanceof StatisticsConfigurationInterface) {
            $template = $statistic->getConfigurationTemplate();
            $view['config_data'] = $statistic->getConfigurationData($account, $installation);
        }

        $view['reload_command'] = ReloadCommand::render($reloadFlag, $id);

        return $this->render($template, $view);
    }
}

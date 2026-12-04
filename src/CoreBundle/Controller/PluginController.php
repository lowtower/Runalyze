<?php

namespace Runalyze\Bundle\CoreBundle\Controller;

use Ajax;
use ConfigTabPlugins;
use Doctrine\Persistence\ManagerRegistry;
use Frontend;
use HTML;
use Icon;
use InvalidArgumentException;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Plugin as PluginInstallation;
use Runalyze\Bundle\CoreBundle\Plugin\Panel\PanelConfigurationInterface;
use Runalyze\Bundle\CoreBundle\Plugin\Panel\PanelRegistry;
use Runalyze\Bundle\CoreBundle\Plugin\Statistics\StatisticsConfigurationInterface;
use Runalyze\Bundle\CoreBundle\Plugin\Statistics\StatisticsInterface;
use Runalyze\Bundle\CoreBundle\Plugin\Statistics\StatisticsRegistry;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;
use Runalyze\Bundle\CoreBundle\Services\LegacyContentResponseFactory;
use Runalyze\Bundle\CoreBundle\Services\LegacyPluginOutputRenderer;
use Runalyze\Bundle\CoreBundle\Services\PluginDiscovery;
use Runalyze\Bundle\CoreBundle\Services\PluginInstallationManager;
use Runalyze\Bundle\CoreBundle\Services\PluginSettingsProvider;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Throwable;

class PluginController extends AbstractPluginsAwareController
{
    public function __construct(
        ManagerRegistry $doctrine,
        PluginInstallationManager $pluginInstallationManager,
        LegacyContentResponseFactory $legacyContentResponseFactory,
        PluginSettingsProvider $pluginSettingsProvider,
        PanelRegistry $panelRegistry,
        ConfigurationManager $configurationManager,
        StatisticsRegistry $statisticsRegistry,
        TokenStorageInterface $tokenStorage,
        ParameterBagInterface $parameterBag,
        RequestStack $requestStack,
        ?TranslatorInterface $translator = null
    ) {
        parent::__construct($doctrine, $pluginInstallationManager, $legacyContentResponseFactory, $pluginSettingsProvider, $panelRegistry, $configurationManager, $statisticsRegistry, $tokenStorage, $parameterBag, $requestStack, $translator);
    }

    /**
     * @throws NotFoundHttpException if "key" does not match an installable plugin
     * @throws Throwable if plugin installation throws
     */
    #[Route(path: '/call/call.Plugin.install.php', methods: ['GET', 'POST'])]
    public function pluginInstallAction(Request $request, PluginDiscovery $pluginDiscovery, LegacyPluginOutputRenderer $outputRenderer): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        $legacyContent = $outputRenderer->render(function () use ($request, $pluginDiscovery): void {
            $pluginKey = $request->query->get('key');

            $availablePluginKeys = $pluginDiscovery->findAvailablePluginKeys();
            $installedPluginKeys = $this->pluginInstallationManager->getInstalledPluginKeys();
            $installableKeys = array_diff($availablePluginKeys, $installedPluginKeys);

            if (! is_string($pluginKey) || ! in_array($pluginKey, $installableKeys, true)) {
                throw $this->createNotFoundException('Unknown or already installed plugin.');
            }

            new Frontend($this->tokenStorage, $this->parameterBag, translator: $this->translator);

            echo '<h1>' . $this->translator->trans('Install') . ' ' . $pluginKey . '</h1>';

            if ($this->pluginInstallationManager->install($pluginKey)) {
                echo HTML::okay($this->translator->trans('The plugin has been successfully installed.'));

                if ($this->panelRegistry->find($pluginKey) instanceof PanelConfigurationInterface
                    || $this->statisticsRegistry->find($pluginKey) instanceof StatisticsConfigurationInterface
                ) {
                    $installations = $this->pluginSettingsProvider->getInstalledPluginData();

                    foreach ($installations as $installationData) {
                        if ($installationData['key'] === $pluginKey) {
                            echo '<ul class="blocklist"><li>';
                            echo Ajax::window('<a href="call/call.Plugin.config.php?id=' . $installationData['id'] . '">'
                                . Icon::$CONF . ' ' . $this->translator->trans('Configuration') . '</a>', 'small');
                            echo '</li></ul>';

                            break;
                        }
                    }
                }

                Ajax::setReloadFlag(Ajax::$RELOAD_ALL);
                echo Ajax::getReloadCommand();
            } else {
                echo HTML::error($this->translator->trans('There was a problem, the plugin could not be installed.'));
            }

            echo '<ul class="blocklist"><li>';
            echo Ajax::window('<a href="' . ConfigTabPlugins::getExternalUrl() . '">' . Icon::$TABLE . ' ' . $this->translator->trans('back to list') . '</a>');
            echo '</li></ul>';
        })->getContent();

        return $this->legacyContentResponseFactory->create($legacyContent, $this->requestStack->getCurrentRequest());
    }

    /**
     * @throws Throwable if a plugin throws
     */
    #[Route(path: '/my/plugin/{id}', name: 'plugin-display', requirements: [
        'id' => '\d+',
    ], methods: ['GET'])]
    public function pluginDisplayAction(int $id, Request $request, ?Account $account = null): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        new Frontend($this->tokenStorage, $this->parameterBag, translator: $this->translator);

        return $this->legacyContentResponseFactory->create(
            $this->getResponseFor($id, $request, $account)->getContent(),
            $request
        );
    }

    /**
     * @throws BadRequestHttpException if the activation state is invalid
     * @throws Throwable if a plugin configuration handler throws
     */
    #[Route(path: '/call/call.Plugin.config.php', name: 'plugin-config', methods: ['GET', 'POST'])]
    public function pluginConfigAction(Request $request, ?Account $account = null): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        $id = $request->query->get('id');

        if (is_scalar($id) && ctype_digit((string) $id) && $account instanceof Account) {
            $installation = $this->pluginInstallationManager->getInstallationForAccount($account, (int) $id);

            if ($installation instanceof PluginInstallation && $installation->isStatistic()) {
                $statistic = $this->statisticsRegistry->find($installation->getKey());

                if ($statistic instanceof StatisticsInterface) {
                    return $this->getStatisticsConfigurationResponse($request, $account, $installation, $statistic);
                }
            }

            if ($installation instanceof PluginInstallation && $installation->isPanel()
                && $this->panelRegistry->has($installation->getKey())
            ) {
                $panel = $this->panelRegistry->get($installation->getKey());

                if ($panel instanceof PanelConfigurationInterface) {
                    new Frontend($this->tokenStorage, $this->parameterBag, translator: $this->translator);
                    $reloadRequired = false;

                    $active = $request->query->get('active');

                    if ($active !== null) {
                        if (! is_string($active) || ! ctype_digit($active)) {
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
                        Ajax::setPluginIDtoReload((int) $id);
                        Ajax::setReloadFlag(Ajax::$RELOAD_PLUGINS);
                        $content .= Ajax::getReloadCommand();
                    }

                    return $this->legacyContentResponseFactory->create($content, $request);
                }

                new Frontend($this->tokenStorage, $this->parameterBag, translator: $this->translator);

                return $this->legacyContentResponseFactory->create(
                    HTML::info($this->translator->trans('This plugin has no configurable options.')),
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
        StatisticsInterface $statistic
    ): Response {
        new Frontend($this->tokenStorage, $this->parameterBag, translator: $this->translator);

        $id = $installation->getId();
        assert($id !== null);

        $active = $request->query->get('active');
        if ($active !== null) {
            if (! is_string($active) || ! ctype_digit($active)) {
                throw new BadRequestHttpException('Invalid plugin activation state.');
            }

            try {
                $this->pluginInstallationManager->setInstalledPluginActive($id, (int) $active);
            } catch (InvalidArgumentException $exception) {
                throw new BadRequestHttpException('Invalid plugin activation state.', $exception);
            }

            Ajax::setReloadFlag(Ajax::$RELOAD_ALL);
        }

        $template = 'my/statistics/configuration.html.twig';
        $view = [
            'plugin_id' => $id,
            'name' => $statistic->getName(),
            'description' => $statistic->getDescription($account),
            'inactive' => $installation->isInactive(),
        ];
        $reloadRequired = $active !== null;

        if ($statistic instanceof StatisticsConfigurationInterface) {
            if ($request->isMethod('POST') && $request->request->get('edit') === 'true') {
                $statistic->updateConfiguration($account, $installation, $request->request->all());
                if (! $reloadRequired) {
                    Ajax::setPluginIDtoReload($id);
                    Ajax::setReloadFlag(Ajax::$RELOAD_PLUGINS);
                    $reloadRequired = true;
                }
            }

            $template = $statistic->getConfigurationTemplate();
            $view['config_data'] = $statistic->getConfigurationData($account, $installation);
        }

        $content = $this->renderView($template, $view);

        if ($reloadRequired) {
            $content .= Ajax::getReloadCommand();
        }

        return $this->legacyContentResponseFactory->create($content, $request);
    }
}

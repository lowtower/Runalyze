<?php

namespace Runalyze\Bundle\CoreBundle\Controller;

use InvalidArgumentException;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Plugin as PluginInstallation;
use Runalyze\Bundle\CoreBundle\Plugin\Panel\PanelRegistry;
use Runalyze\Bundle\CoreBundle\Plugin\Panel\PanelRequestHandlerInterface;
use Runalyze\Bundle\CoreBundle\Plugin\Statistics\StatisticsActionHandlerInterface;
use Runalyze\Bundle\CoreBundle\Plugin\Statistics\StatisticsInterface;
use Runalyze\Bundle\CoreBundle\Plugin\Statistics\StatisticsRegistry;
use Runalyze\Bundle\CoreBundle\Plugin\Statistics\StatisticsRequestHandlerInterface;
use Runalyze\Bundle\CoreBundle\Services\PluginInstallationManager;
use Runalyze\Bundle\CoreBundle\Services\PluginSettingsProvider;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Contracts\Translation\TranslatorInterface;
use Throwable;

abstract class AbstractPluginsAwareController extends AbstractController
{
    public function __construct(
        protected PluginInstallationManager $pluginInstallationManager,
        protected PluginSettingsProvider $pluginSettingsProvider,
        protected PanelRegistry $panelRegistry,
        protected StatisticsRegistry $statisticsRegistry,
        protected readonly TranslatorInterface $translator
    ) {}

    /**
     * @throws Throwable if a plugin throws
     */
    protected function getResponseForAllEnabledPanels(Request $request, Account $account): Response
    {
        $content = '';

        foreach ($this->pluginSettingsProvider->getInstalledPluginData() as $pluginData) {
            if ($pluginData['type'] !== PluginInstallation::TYPE_PANEL || $pluginData['active'] === PluginInstallation::STATE_INACTIVE
                || ! $this->panelRegistry->has($pluginData['key'])
            ) {
                continue;
            }

            $installation = $this->pluginInstallationManager->getInstallationForAccount($account, $pluginData['id']);

            if ($installation instanceof PluginInstallation) {
                $panel = $this->panelRegistry->get($pluginData['key']);
                $panelContent = $this->renderView($panel->getTemplate(), $this->getPanelView($account, $installation, $request));
                $panelClass = $panel->shouldReloadAfterTraining() ? 'panel' : 'panel dont-reload-for-training';
                $content .= '<div class="' . $panelClass . '" id="panel-' . $pluginData['id'] . '">' . $panelContent . '</div>';
            }
        }

        return new Response($content);
    }

    /**
     * @throws AccessDeniedException if the CSRF token is invalid
     */
    protected function checkWriteToken(Request $request): void
    {
        if (! $this->isCsrfTokenValid('panel-write', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
    }

    /**
     * @throws AccessDeniedException if an action is submitted with an invalid CSRF token
     * @throws Throwable if a plugin throws
     */
    protected function getResponseFor(int $pluginId, Request $request, Account $account): Response
    {
        $installation = $this->pluginInstallationManager->getInstallationForAccount($account, $pluginId);

        if (
            $installation instanceof PluginInstallation
            && $installation->isPanel()
            && ! $installation->isInactive()
            && $this->panelRegistry->has($installation->getKey())
        ) {
            return $this->render('my/panels/window.html.twig', [
                'panel_template' => $this->panelRegistry->get($installation->getKey())->getTemplate(),
                ...$this->getPanelView($account, $installation, $request),
            ]);
        }

        if ($installation instanceof PluginInstallation && $installation->isStatistic()) {
            $statistic = $this->statisticsRegistry->find($installation->getKey());

            if ($statistic instanceof StatisticsInterface) {
                if ($statistic instanceof StatisticsRequestHandlerInterface) {
                    $statistic->handleRequest($account, $installation, $request->query);
                }

                if ($request->isMethod('POST') && $statistic instanceof StatisticsActionHandlerInterface) {
                    $this->checkWriteToken($request);
                    $statistic->handleAction($account, $installation, $request->query);
                }

                return $this->render($statistic->getTemplate(), $statistic->present($account, $installation, $request->query));
            }
        }

        return $this->render('my/plugin_message.html.twig', [
            'type' => 'error',
            'message' => $this->translator->trans('The plugin could not be found.'),
        ]);
    }

    /**
     * @return array{plugin_id: int|null, is_hidden: bool, panel_data: array<string, mixed>}
     *
     * @throws InvalidArgumentException if a panel rejects the installation or request parameters
     */
    private function getPanelView(Account $account, PluginInstallation $installation, Request $request): array
    {
        $panel = $this->panelRegistry->get($installation->getKey());

        if ($panel instanceof PanelRequestHandlerInterface) {
            $panel->handleRequest($account, $installation, $request->query->all());
        }

        return [
            'plugin_id' => $installation->getId(),
            'is_hidden' => $installation->isHidden(),
            'panel_data' => $panel->present($account, $installation),
        ];
    }
}

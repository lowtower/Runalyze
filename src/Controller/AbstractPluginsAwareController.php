<?php

namespace App\Controller;

use App\Entity\Account;
use App\Entity\Plugin as PluginInstallation;
use App\Plugin\Panel\PanelRegistry;
use App\Plugin\Panel\PanelRequestHandlerInterface;
use App\Plugin\Statistics\StatisticsActionHandlerInterface;
use App\Plugin\Statistics\StatisticsInterface;
use App\Plugin\Statistics\StatisticsRegistry;
use App\Plugin\Statistics\StatisticsRequestHandlerInterface;
use App\Services\PluginInstallationManager;
use App\Services\PluginSettingsProvider;
use InvalidArgumentException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Contracts\Translation\TranslatorInterface;
use Throwable;

/**
 * @phpstan-type PanelView array{plugin_id: int|null, is_hidden: bool, panel_data: array<string, mixed>}
 */
abstract class AbstractPluginsAwareController extends AbstractController
{
    private const string SESSION_STATISTICS_FILTERS = 'statistics.filters';

    /**
     * Query parameters for the sport and the period that all statistics share
     */
    private const array STATISTICS_FILTERS = ['sport', 'jahr'];

    public function __construct(
        protected PluginInstallationManager $pluginInstallationManager,
        protected PluginSettingsProvider $pluginSettingsProvider,
        protected PanelRegistry $panelRegistry,
        protected StatisticsRegistry $statisticsRegistry,
        protected readonly TranslatorInterface $translator
    ) {}

    /**
     * @return list<array{id: int, template: string, reloads_after_training: bool, view: PanelView}>
     *
     * @throws Throwable if a plugin throws
     */
    protected function enabledPanels(Request $request, Account $account): array
    {
        $panels = [];

        foreach ($this->pluginSettingsProvider->getInstalledPluginData() as $pluginData) {
            if ($pluginData['type'] !== PluginInstallation::TYPE_PANEL || $pluginData['active'] === PluginInstallation::STATE_INACTIVE
                || ! $this->panelRegistry->has($pluginData['key'])
            ) {
                continue;
            }

            $installation = $this->pluginInstallationManager->getInstallationForAccount($account, $pluginData['id']);

            if ($installation instanceof PluginInstallation) {
                $panel = $this->panelRegistry->get($pluginData['key']);
                $panels[] = [
                    'id' => $pluginData['id'],
                    'template' => $panel->getTemplate(),
                    'reloads_after_training' => $panel->shouldReloadAfterTraining(),
                    'view' => $this->getPanelView($account, $installation, $request),
                ];
            }
        }

        return $panels;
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
            return $this->render('plugins/panels/window.html.twig', [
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

                    if (! $request->isXmlHttpRequest()) {
                        return $this->redirectToRoute('plugin-display', [
                            'id' => $pluginId,
                            'dat' => null,
                        ] + $request->query->all(), Response::HTTP_SEE_OTHER);
                    }
                }

                return $this->render($statistic->getTemplate(), $statistic->present($account, $installation, $this->queryWithSharedFilters($request)));
            }
        }

        return $this->render('plugins/message.html.twig', [
            'type' => 'error',
            'message' => $this->translator->trans('The plugin could not be found.'),
        ]);
    }

    /**
     * Keeps the chosen sport and period for all statistics until the logout.
     *
     * @return InputBag<string|int|float|bool|null>
     */
    private function queryWithSharedFilters(Request $request): InputBag
    {
        $query = $request->query->all();
        $session = $request->getSession();
        $chosen = array_filter(array_intersect_key($query, array_flip(self::STATISTICS_FILTERS)), is_string(...));
        $filters = $chosen + $session->get(self::SESSION_STATISTICS_FILTERS, []);
        $session->set(self::SESSION_STATISTICS_FILTERS, $filters);

        return new InputBag($query + $filters);
    }

    /**
     * @return PanelView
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

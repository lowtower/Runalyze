<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Controller\Internal;

use Runalyze\Bundle\CoreBundle\Controller\AbstractPluginsAwareController;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Plugin;
use Runalyze\Bundle\CoreBundle\Plugin\Panel\PanelRegistry;
use Runalyze\Bundle\CoreBundle\Plugin\Statistics\StatisticsRegistry;
use Runalyze\Bundle\CoreBundle\Repository\PluginRepository;
use Runalyze\Bundle\CoreBundle\Services\PluginInstallationManager;
use Runalyze\Bundle\CoreBundle\Services\PluginSettingsProvider;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route(path: '/_internal/plugin')]
#[IsGranted('ROLE_USER')]
class PluginController extends AbstractPluginsAwareController
{
    public function __construct(
        private readonly PluginRepository $pluginRepository,
        PluginInstallationManager $pluginInstallationManager,
        PluginSettingsProvider $pluginSettingsProvider,
        PanelRegistry $panelRegistry,
        StatisticsRegistry $statisticsRegistry,
        TranslatorInterface $translator
    ) {
        parent::__construct($pluginInstallationManager, $pluginSettingsProvider, $panelRegistry, $statisticsRegistry, $translator);
    }

    /**
     * @throws AccessDeniedException if no plugin with the given id exists for the current account
     */
    private function getPluginOwnedByAccountOrFail(int $id, Account $account): Plugin
    {
        $plugin = $this->pluginRepository
            ->findForAccountAndId($account, $id);

        if (! $plugin instanceof Plugin) {
            throw $this->createAccessDeniedException();
        }

        return $plugin;
    }

    /**
     * @throws AccessDeniedException
     */
    #[Route(path: '/toggle/{id}', name: 'internal-plugin-toggle', methods: ['POST'])]
    public function togglePanelAction(int $id, Request $request, #[CurrentUser] Account $account): JsonResponse
    {
        $this->checkPanelWriteToken($request);
        $plugin = $this->getPluginOwnedByAccountOrFail($id, $account);

        $this->pluginRepository
            ->toggleHidden($plugin);

        return new JsonResponse();
    }

    /**
     * @throws AccessDeniedException
     */
    #[Route(path: '/move/{id}/up', name: 'internal-plugin-move-up', methods: ['POST'])]
    public function movePanelUpAction(int $id, Request $request, #[CurrentUser] Account $account): JsonResponse
    {
        $this->checkPanelWriteToken($request);
        $plugin = $this->getPluginOwnedByAccountOrFail($id, $account);

        $this->pluginRepository
            ->movePanelUp($plugin);

        return new JsonResponse();
    }

    /**
     * @throws AccessDeniedException
     */
    #[Route(path: '/move/{id}/down', name: 'internal-plugin-move-down', methods: ['POST'])]
    public function movePanelDownAction(int $id, Request $request, #[CurrentUser] Account $account): JsonResponse
    {
        $this->checkPanelWriteToken($request);
        $plugin = $this->getPluginOwnedByAccountOrFail($id, $account);

        $this->pluginRepository
            ->movePanelDown($plugin);

        return new JsonResponse();
    }

    /**
     * @throws AccessDeniedException
     */
    private function checkPanelWriteToken(Request $request): void
    {
        if (! $this->isCsrfTokenValid('panel-write', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
    }

    /**
     * @throws AccessDeniedException
     * @throws \Throwable if a registered plugin throws while building the panels' content
     */
    #[Route(path: '/all-panels', name: 'internal-plugin-all-panels', methods: ['GET'])]
    public function contentPanelsAction(Request $request, #[CurrentUser] Account $account): Response
    {
        return $this->render('dashboard/panels.html.twig', [
            'panels' => $this->enabledPanels($request, $account),
        ]);
    }
}

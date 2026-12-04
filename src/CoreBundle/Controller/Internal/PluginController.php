<?php

namespace Runalyze\Bundle\CoreBundle\Controller\Internal;

use Doctrine\Persistence\ManagerRegistry;
use Frontend;
use Runalyze\Bundle\CoreBundle\Controller\AbstractPluginsAwareController;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Plugin;
use Runalyze\Bundle\CoreBundle\Plugin\Panel\PanelRegistry;
use Runalyze\Bundle\CoreBundle\Plugin\Statistics\StatisticsRegistry;
use Runalyze\Bundle\CoreBundle\Repository\PluginRepository;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;
use Runalyze\Bundle\CoreBundle\Services\LegacyContentResponseFactory;
use Runalyze\Bundle\CoreBundle\Services\PluginInstallationManager;
use Runalyze\Bundle\CoreBundle\Services\PluginSettingsProvider;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route(path: '/_internal/plugin')]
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

    protected function getPluginRepository(): PluginRepository
    {
        return $this->doctrine
            ->getRepository(Plugin::class);
    }

    /**
     * @throws AccessDeniedException if no plugin with the given id exists for the current account
     */
    private function getPluginOwnedByAccountOrFail(int $id, ?Account $account = null): Plugin
    {
        $plugin = $this->getPluginRepository()
            ->find($id);

        if ($plugin === null || $plugin->getAccount()->getId() != $account->getId()) {
            throw $this->createAccessDeniedException();
        }

        return $plugin;
    }

    /**
     * @throws AccessDeniedException
     */
    #[Route(path: '/toggle/{id}', name: 'internal-plugin-toggle', methods: ['GET'])]
    public function togglePanelAction(int $id, ?Account $account = null): JsonResponse
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        $plugin = $this->getPluginOwnedByAccountOrFail($id, $account);

        $this->getPluginRepository()
            ->toggleHidden($plugin);

        return new JsonResponse();
    }

    /**
     * @throws AccessDeniedException
     */
    #[Route(path: '/move/{id}/up', name: 'internal-plugin-move-up', methods: ['GET'])]
    public function movePanelUpAction(int $id, ?Account $account = null): JsonResponse
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        $plugin = $this->getPluginOwnedByAccountOrFail($id, $account);

        $this->getPluginRepository()
            ->movePanelUp($plugin);

        return new JsonResponse();
    }

    /**
     * @throws AccessDeniedException
     */
    #[Route(path: '/move/{id}/down', name: 'internal-plugin-move-down', methods: ['GET'])]
    public function movePanelDownAction(int $id, ?Account $account = null): JsonResponse
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        $plugin = $this->getPluginOwnedByAccountOrFail($id, $account);

        $this->getPluginRepository()
            ->movePanelDown($plugin);

        return new JsonResponse();
    }

    /**
     * @throws AccessDeniedException
     * @throws \Throwable if a legacy plugin throws while building the panels' content
     */
    #[Route(path: '/all-panels', name: 'internal-plugin-all-panels', methods: ['GET'])]
    public function contentPanelsAction(Request $request, ?Account $account = null): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        new Frontend($this->tokenStorage, $this->parameterBag, translator: $this->translator);

        return $this->getResponseForAllEnabledPanels($request, $account);
    }
}

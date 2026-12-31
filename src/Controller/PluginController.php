<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Account;
use App\Plugin\Panel\PanelRegistry;
use App\Plugin\Statistics\StatisticsRegistry;
use App\Services\Dashboard\DashboardStatisticsProvider;
use App\Services\PluginInstallationManager;
use App\Services\PluginSettingsProvider;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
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
        TranslatorInterface $translator,
        private readonly DashboardStatisticsProvider $statisticsProvider
    ) {
        parent::__construct($pluginInstallationManager, $pluginSettingsProvider, $panelRegistry, $statisticsRegistry, $translator);
    }

    /**
     * @throws Throwable if a plugin throws
     */
    #[Route(path: '/plugin/{id}', name: 'plugin-display', requirements: [
        'id' => '\d+',
    ], methods: ['GET', 'POST'])]
    public function pluginDisplayAction(int $id, Request $request, #[CurrentUser] Account $account): Response
    {
        return $this->getResponseFor($id, $request, $account, $this->statisticsProvider->navigation($id));
    }
}

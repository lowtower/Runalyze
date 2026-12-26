<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Controller;

use Runalyze\Bundle\CoreBundle\Component\Configuration\GeneralSettingsForm;
use Runalyze\Bundle\CoreBundle\Component\Search\SearchFormOptions;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Plugin;
use Runalyze\Bundle\CoreBundle\Services\Activity\SharedActivityUrlGenerator;
use Runalyze\Bundle\CoreBundle\Services\AjaxLoginResponseFactory;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;
use Runalyze\Bundle\CoreBundle\Services\Configuration\GeneralSettingsRenderer;
use Runalyze\Bundle\CoreBundle\Services\Configuration\SettingsSubmissionValidator;
use Runalyze\Bundle\CoreBundle\Services\Dashboard\DataBrowserFactory;
use Runalyze\Bundle\CoreBundle\Services\PluginInstallationManager;
use Runalyze\Bundle\CoreBundle\Services\PluginSettingsProvider;
use Runalyze\Bundle\CoreBundle\Services\ReloadCommand;
use Runalyze\Bundle\CoreBundle\Services\ReloadFlag;
use Runalyze\Bundle\CoreBundle\Services\SumPlotFactory;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Throwable;

class CallController extends AbstractController
{
    public function __construct(
        private readonly PluginInstallationManager $pluginInstallationManager,
        private readonly PluginSettingsProvider $pluginSettingsProvider
    ) {}

    /**
     * @throws Throwable if the data browser throws
     */
    #[Route(path: '/call/call.DataBrowser.display.php', methods: ['GET'])]
    #[Route(path: 'databrowser', name: 'databrowser', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function dataBrowserAction(
        Request $request,
        SharedActivityUrlGenerator $sharedActivityUrls,
        DataBrowserFactory $dataBrowserFactory,
        #[CurrentUser]
        Account $account
    ): Response {
        return $this->render('my/data_browser_window.html.twig', $dataBrowserFactory->create($account, $request->query->all())->templateData($sharedActivityUrls));
    }

    /**
     * @throws Throwable if the settings cannot be updated or rendered
     */
    #[Route(path: '/settings', name: 'settings', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_USER')]
    public function windowConfigAction(
        Request $request,
        SearchFormOptions $formOptions,
        GeneralSettingsRenderer $generalSettingsRenderer,
        ConfigurationManager $configurationManager,
        SettingsSubmissionValidator $settingsSubmissionValidator,
        CsrfTokenManagerInterface $csrfTokenManager,
        #[CurrentUser]
        Account $account
    ): Response {
        $key = (string) ($request->query->get('key') ?? $request->request->get('key') ?? '');
        $form = ($request->query->get('form') ?? $request->request->get('form')) === 'true';
        $external = ($request->query->get('external') ?? $request->request->get('external')) === 'true';
        $submitted = $request->isMethod('POST') && $form;
        $showContainer = $key === '' || $form || $external;

        $postData = $request->request->all();

        if ($key === 'config_tab_plugins') {
            $reloadFlag = ReloadFlag::NONE;
            if ($submitted) {
                $settings = $settingsSubmissionValidator->parsePluginSettingsSubmission($postData);
                $reloadFlag = $this->pluginInstallationManager->updateInstalledPluginSettings($settings) ? ReloadFlag::ALL : ReloadFlag::NONE;
            }

            return $this->render('settings/plugins/tab.html.twig', [
                'submitted' => $submitted,
                'show_container' => $showContainer,
                'reload_command' => ReloadCommand::render($reloadFlag),
                'csrf_token' => $csrfTokenManager->getToken('plugin_settings')->getValue(),
                'panels' => $this->pluginSettingsProvider->getInstalledPluginAdminEntries(Plugin::TYPE_PANEL),
                'statistics' => $this->pluginSettingsProvider->getInstalledPluginAdminEntries(Plugin::TYPE_STAT),
                'available_plugins' => $this->pluginSettingsProvider->getAvailablePluginAdminEntries(),
                'panel_type' => Plugin::TYPE_PANEL,
                'active_state' => Plugin::STATE_ACTIVE,
                'hidden_state' => Plugin::STATE_HIDDEN,
                'inactive_state' => Plugin::STATE_INACTIVE,
            ]);
        }

        $tab = in_array($key, ['', 'config_tab_general'], true)
            ? GeneralSettingsForm::fromConfiguration(
                $configurationManager->getList($account),
                $formOptions->sportsForAccount($account->requireId())
            )
            : null;
        $generalSettings = $submitted && $tab instanceof GeneralSettingsForm
            ? $settingsSubmissionValidator->parseGeneralSettingsSubmission($postData, $tab)
            : [];
        $generalToken = $tab instanceof GeneralSettingsForm ? $csrfTokenManager->getToken('general_settings')->getValue() : null;

        return new Response($generalSettingsRenderer->render($account, $tab, $submitted, $showContainer, $generalSettings, $generalToken));
    }

    #[Route(path: '/call/window.plotSumData.php', name: 'runalyze_core_call_windowsplotsumdata', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function windowsPlotSumDataAction(
        Request $request,
        SumPlotFactory $plotFactory,
        #[CurrentUser]
        Account $account
    ): Response {
        $plot = $plotFactory->create($account, $request->query, $this->generateUrl('runalyze_core_call_windowsplotsumdata'));

        return $this->render('my/plot_sum_data_window.html.twig', $plot);
    }

    #[Route(path: '/call/login.php', methods: ['GET', 'POST'])]
    public function loginAction(Request $request, AjaxLoginResponseFactory $ajaxLoginResponseFactory): Response
    {
        return $ajaxLoginResponseFactory->create($request);
    }
}

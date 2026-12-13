<?php

namespace Runalyze\Bundle\CoreBundle\Controller;

use ConfigTabGeneral;
use ConfigTabPlugins;
use ConfigTabs;
use Frontend;
use Runalyze\Bundle\CoreBundle\Component\Search\SearchFormOptions;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Services\Activity\SharedActivityUrlGenerator;
use Runalyze\Bundle\CoreBundle\Services\AjaxLoginResponseFactory;
use Runalyze\Bundle\CoreBundle\Services\Dashboard\DataBrowserFactory;
use Runalyze\Bundle\CoreBundle\Services\LegacyContentResponseFactory;
use Runalyze\Bundle\CoreBundle\Services\LegacyPluginOutputRenderer;
use Runalyze\Bundle\CoreBundle\Services\PluginInstallationManager;
use Runalyze\Bundle\CoreBundle\Services\PluginSettingsProvider;
use Runalyze\Bundle\CoreBundle\Services\SumPlotFactory;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Throwable;

class CallController extends AbstractController
{
    use AppServiceSubscriberTrait;

    public function __construct(
        private TokenStorageInterface $tokenStorage,
        private ParameterBagInterface $parameterBag,
        private PluginInstallationManager $pluginInstallationManager,
        private PluginSettingsProvider $pluginSettingsProvider,
        private LegacyPluginOutputRenderer $legacyPluginOutputRenderer,
        private LegacyContentResponseFactory $legacyContentResponseFactory,
        private readonly TranslatorInterface $translator
    ) {}

    /**
     * @throws Throwable if the data browser throws
     */
    #[Route(path: '/call/call.DataBrowser.display.php', methods: ['GET'])]
    #[Route(path: 'databrowser', name: 'databrowser', methods: ['GET'])]
    public function dataBrowserAction(
        Request $request,
        SharedActivityUrlGenerator $sharedActivityUrls,
        DataBrowserFactory $dataBrowserFactory,
        ?Account $account = null
    ): Response {
        $this->denyAccessUnlessGranted('ROLE_USER');
        if (! $account instanceof Account || $account->getId() === null) {
            throw $this->createAccessDeniedException();
        }

        new Frontend($this->tokenStorage, $this->parameterBag, translator: $this->translator);

        $dataBrowserContent = $this->renderView('my/data_browser.html.twig', $dataBrowserFactory->create($account, $request->query->all())->templateData($sharedActivityUrls));

        return $this->legacyContentResponseFactory->create($dataBrowserContent, $request);
    }

    /**
     * @throws Throwable if the legacy config tabs throw
     */
    #[Route(path: '/settings', name: 'settings', methods: ['GET', 'POST'])]
    public function windowConfigAction(Request $request, SearchFormOptions $formOptions): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');
        $account = $this->getUser();
        if (! $account instanceof Account || $account->getId() === null) {
            throw $this->createAccessDeniedException();
        }

        $key = (string) ($request->query->get('key') ?? $request->request->get('key') ?? '');
        $form = ($request->query->get('form') ?? $request->request->get('form')) === 'true';
        $external = ($request->query->get('external') ?? $request->request->get('external')) === 'true';
        $submitted = $request->isMethod('POST') && $form;
        $showContainer = $key === '' || $form || $external;

        new Frontend($this->tokenStorage, $this->parameterBag, translator: $this->translator);

        $sportOptions = $formOptions->sportsForAccount($account->getId());
        $legacyContent = $this->legacyPluginOutputRenderer->render(function () use ($key, $submitted, $showContainer, $sportOptions): void {
            $ConfigTabs = new ConfigTabs($this->translator);
            $ConfigTabs->addDefaultTab(new ConfigTabGeneral($this->translator, $sportOptions));
            $ConfigTabs->addTab(new ConfigTabPlugins(
                $this->pluginInstallationManager,
                $this->pluginSettingsProvider,
                $this->translator
            ));
            $ConfigTabs->display($key, $submitted, $showContainer);

            echo '<template data-runalyze-command="reset-overlay-classes"></template>';
        })->getContent();

        return $this->legacyContentResponseFactory->create($legacyContent, $request);
    }

    #[Route(path: '/call/window.plotSumData.php', name: 'runalyze_core_call_windowsplotsumdata', methods: ['GET'])]
    public function windowsPlotSumDataAction(
        Request $request,
        SumPlotFactory $plotFactory,
        ?Account $account = null
    ): Response {
        $this->denyAccessUnlessGranted('ROLE_USER');
        if (! $account instanceof Account || $account->getId() === null) {
            throw $this->createAccessDeniedException();
        }

        new Frontend($this->tokenStorage, $this->parameterBag, translator: $this->translator);

        $plot = $plotFactory->create($account, $request->query, $this->generateUrl('runalyze_core_call_windowsplotsumdata'));

        return $this->legacyContentResponseFactory->create(
            $this->renderView('shared/athlete/plot_sum_data.html.twig', $plot),
            $request
        );
    }

    #[Route(path: '/call/login.php', methods: ['GET', 'POST'])]
    public function loginAction(Request $request, AjaxLoginResponseFactory $ajaxLoginResponseFactory): Response
    {
        return $ajaxLoginResponseFactory->create($request);
    }
}

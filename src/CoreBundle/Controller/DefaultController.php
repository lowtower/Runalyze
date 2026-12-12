<?php

namespace Runalyze\Bundle\CoreBundle\Controller;

use DataBrowser;
use Doctrine\Persistence\ManagerRegistry;
use Frontend;
use Runalyze\Activity\Distance;
use Runalyze\Bundle\CoreBundle\Component\Account\FirstAdministrator;
use Runalyze\Bundle\CoreBundle\Component\Account\Registration;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Training;
use Runalyze\Bundle\CoreBundle\Form\FeedbackType;
use Runalyze\Bundle\CoreBundle\Form\RegistrationType;
use Runalyze\Bundle\CoreBundle\Plugin\Panel\PanelRegistry;
use Runalyze\Bundle\CoreBundle\Plugin\Statistics\StatisticsRegistry;
use Runalyze\Bundle\CoreBundle\Repository\AccountRepository;
use Runalyze\Bundle\CoreBundle\Repository\TrainingRepository;
use Runalyze\Bundle\CoreBundle\Services\AccountMailer;
use Runalyze\Bundle\CoreBundle\Services\Activity\ActivityShareMenu;
use Runalyze\Bundle\CoreBundle\Services\Activity\AgeGradeLookup;
use Runalyze\Bundle\CoreBundle\Services\Activity\SharedActivityUrlGenerator;
use Runalyze\Bundle\CoreBundle\Services\AjaxLoginResponseFactory;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;
use Runalyze\Bundle\CoreBundle\Services\Dashboard\DashboardStatisticsProvider;
use Runalyze\Bundle\CoreBundle\Services\LegacyContentResponseFactory;
use Runalyze\Bundle\CoreBundle\Services\PluginInstallationManager;
use Runalyze\Bundle\CoreBundle\Services\PluginSettingsProvider;
use Runalyze\Bundle\CoreBundle\Services\UnsubscribeHashGenerator;
use Runalyze\View\Activity\Context as ActivityContext;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;
use Symfony\Contracts\Translation\TranslatorInterface;
use Throwable;
use TrainingView;
use Twig\Environment;

/**
 * @package Runalyze\Bundle\CoreBundle\Controller
 */
class DefaultController extends AbstractPluginsAwareController
{
    public function __construct(
        ManagerRegistry $doctrine,
        PluginInstallationManager $pluginInstallationManager,
        LegacyContentResponseFactory $legacyContentResponseFactory,
        PluginSettingsProvider $pluginSettingsProvider,
        PanelRegistry $panelRegistry,
        private readonly AuthorizationCheckerInterface $authorizationChecker,
        private readonly AuthenticationUtils $authenticationUtils,
        TokenStorageInterface $tokenStorage,
        ParameterBagInterface $parameterBag,
        private readonly AccountMailer $accountMailer,
        ConfigurationManager $configurationManager,
        StatisticsRegistry $statisticsRegistry,
        RequestStack $requestStack,
        private readonly ActivityShareMenu $shareMenu,
        private readonly SharedActivityUrlGenerator $sharedActivityUrls,
        private readonly AgeGradeLookup $ageGradeLookup,
        TranslatorInterface $translator
    ) {
        parent::__construct(
            $doctrine,
            $pluginInstallationManager,
            $legacyContentResponseFactory,
            $pluginSettingsProvider,
            $panelRegistry,
            $configurationManager,
            $statisticsRegistry,
            $tokenStorage,
            $parameterBag,
            $requestStack,
            $translator
        );
    }

    protected function getAccountRepository(): AccountRepository
    {
        return $this->doctrine
            ->getRepository(Account::class);
    }

    /**
     * @throws Throwable if a dashboard plugin throws
     */
    #[Route(path: '/dashboard', name: 'dashboard', methods: ['GET'])]
    public function dashboardAction(Request $request, DashboardStatisticsProvider $dashboardStatisticsProvider, ?Account $account = null): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        return $this->renderDashboard($request, $dashboardStatisticsProvider, $account);
    }

    /**
     * @return array{navigation: string, content: string}
     */
    private function getDashboardStatisticsContent(
        DashboardStatisticsProvider $provider,
        Request $request,
        Account $account,
        int $accountId
    ): array {
        $statistics = $provider->getStatistics($request);

        if ($statistics->activityId !== null) {
            $context = new ActivityContext($statistics->activityId, $accountId, ageGradeLookup: $this->ageGradeLookup->getLookup($account), translator: $this->translator);
            /** @var TrainingRepository $repository */
            $repository = $this->doctrine->getRepository(Training::class);
            $time = $context->activity()->timestamp();
            $trainingView = new TrainingView(
                $context,
                $this->shareMenu->links($context, $request),
                $repository->getIdOfPreviousActivityForAccount($account, $statistics->activityId, $time),
                $repository->getIdOfNextActivityForAccount($account, $statistics->activityId, $time),
                $this->translator
            );
            $content = $this->renderView('activity/training_view.html.twig', $trainingView->templateData());
        } elseif ($statistics->pluginId !== null) {
            $fragmentRequest = $request->duplicate();
            $fragmentRequest->headers->set('X-Requested-With', 'XMLHttpRequest');

            $this->requestStack->push($fragmentRequest);

            try {
                $response = $this->getResponseFor($statistics->pluginId, $fragmentRequest, $account);
                $content = $response->getContent() ?: '';
            } finally {
                $this->requestStack->pop();
            }
        } else {
            $content = $this->translator->trans('<em>There are no statistics available. Activate a plugin in your configuration.</em>');
        }

        return [
            'navigation' => $this->renderView('dashboard/statistics_navigation.html.twig', [
                'navigation' => $statistics->navigation,
            ]),
            'content' => $content,
        ];
    }

    /**
     * @throws Throwable if a dashboard plugin throws
     */
    #[Route(path: '/', name: 'base_url', methods: ['GET'])]
    public function indexAction(Request $request, DashboardStatisticsProvider $dashboardStatisticsProvider, ?Account $account = null): Response
    {
        if ($this->authorizationChecker->isGranted('IS_AUTHENTICATED_FULLY') || $this->authorizationChecker->isGranted('IS_AUTHENTICATED_REMEMBERED')) {
            if ($request->isXmlHttpRequest()) {
                return $this->renderDashboard($request, $dashboardStatisticsProvider, $account);
            }

            return $this->redirectToRoute('dashboard');
        }

        return $this->redirectToRoute('login');
    }

    #[Route(path: '/{_locale}/register', name: 'register', methods: ['GET', 'POST'])]
    public function registerAction(
        Request $request,
        UserPasswordHasherInterface $passwordEncoder,
        Environment $twig,
        TranslatorInterface $translator,
        FirstAdministrator $firstAdministrator,
    ): Response {
        if (! $this->parameterBag->get('app.user_can_register') || $firstAdministrator->blocksPublicRegistration()) {
            return $this->render('register/disabled.html.twig');
        }

        $account = new Account();
        $form = $this->createForm(RegistrationType::class, $account);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $registration = new Registration($this->doctrine->getManager(), $passwordEncoder, $this->translator);
            $registration->setAccount($account);

            $registration->setLocale($request->getLocale());
            $registration->setTimezoneByName((string) $form->get('textTimezone')->getData());

            if (! $this->parameterBag->get('app.user_disable_account_activation')) {
                $registration->requireAccountActivation();
            }

            $registration->setPassword($account->getPlainPassword());
            $account = $registration->registerAccount();

            if ($this->parameterBag->get('app.user_disable_account_activation')) {
                return $this->render('account/activate/success.html.twig', [
                    'username' => $account->getUsername(),
                    'alreadyActivated' => false,
                ]);
            }

            $this->accountMailer->sendActivationLinkTo($account);

            return $this->render('register/mail_delivered.html.twig', [
                'num' => $this->collectStatistics(),
            ]);
        }

        return $this->render('register/form.html.twig', [
            'form' => $form->createView(),
            'num' => $this->collectStatistics(),
        ]);
    }

    #[Route(path: '/{_locale}/login', name: 'login', methods: ['GET', 'POST'])]
    public function loginAction(Request $request, AjaxLoginResponseFactory $ajaxLoginResponseFactory): RedirectResponse|Response
    {
        if ($this->authorizationChecker->isGranted('IS_AUTHENTICATED_FULLY')) {
            return $this->redirectToRoute('dashboard');
        }

        if ($request->isXmlHttpRequest()) {
            return $ajaxLoginResponseFactory->create($request);
        }

        $error = $this->authenticationUtils->getLastAuthenticationError();

        return $this->render('login/form.html.twig', [
            'error' => $error,
            'num' => $this->collectStatistics(),
        ]);
    }

    #[Route(path: '/{_locale}/login_check', name: 'login_check', methods: ['POST'])]
    public function loginCheckAction(): void {}

    #[Route(path: '/logout', name: 'logout', methods: ['GET'])]
    public function logoutAction(): RedirectResponse
    {
        return $this->redirectToRoute('login');
    }

    /**
     * @return array<string, int|string> ['user' => (int)..., 'distance' => (string)...]
     */
    protected function collectStatistics(): array
    {
        $repository = $this->getAccountRepository();
        $numUser = $repository->getAmountOfActivatedUsers();

        /** @var TrainingRepository $repository */
        $repository = $this->doctrine
            ->getRepository(Training::class);
        $numDistance = (float) $repository->getAmountOfLoggedKilometers();

        return [
            'user' => (int) $numUser,
            'distance' => new Distance($numDistance, $this->configurationManager->getList()->getGeneral()->getDistanceUnitSystem(), $this->translator)->string(),
        ];
    }

    /**
     * @throws Throwable if a dashboard plugin throws
     */
    private function renderDashboard(Request $request, DashboardStatisticsProvider $dashboardStatisticsProvider, ?Account $account): Response
    {
        $accountId = $account?->getId();
        if ($accountId === null) {
            throw $this->createAccessDeniedException();
        }

        new Frontend($this->tokenStorage, $this->parameterBag, translator: $this->translator);

        $dataBrowserContent = $this->renderView('my/data_browser.html.twig', new DataBrowser($accountId, $request->query->all(), translator: $this->translator)->templateData($this->sharedActivityUrls));

        $panelsContent = $this->getResponseForAllEnabledPanels($request, $account)
            ->getContent();
        $dashboardStatistics = $this->getDashboardStatisticsContent($dashboardStatisticsProvider, $request, $account, $accountId);

        return $this->render('dashboard/base.html.twig', [
            'dataBrowserContent' => $dataBrowserContent,
            'panelsContent' => $panelsContent,
            'statisticsNavigationContent' => $dashboardStatistics['navigation'],
            'statisticsContent' => $dashboardStatistics['content'],
        ]);
    }

    /**
     * @throws Throwable if a dashboard plugin throws
     */
    #[Route(path: '/index.php', methods: ['GET'])]
    public function indexPhpAction(Request $request, DashboardStatisticsProvider $dashboardStatisticsProvider, ?Account $account = null): Response|RedirectResponse
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        if ($request->isXmlHttpRequest()) {
            return $this->renderDashboard($request, $dashboardStatisticsProvider, $account);
        }

        return $this->redirectToRoute('base_url');
    }

    #[Route(path: '/login.php', methods: ['GET', 'POST'])]
    public function loginPhpAction(): RedirectResponse
    {
        return $this->redirectToRoute('dashboard');
    }

    #[Route(path: '/unsubscribe/{mail}/{hash}', name: 'unsubscribe-mail', methods: ['GET'])]
    public function unsubscribeMailAction(string $mail, string $hash, UnsubscribeHashGenerator $unsubscribeHashGenerator): Response
    {
        $repository = $this->getAccountRepository();
        $account = $repository->findOneBy([
            'mail' => $mail,
        ]);

        if ($account !== null && $unsubscribeHashGenerator->isValid($account->getUsername(), $hash)) {
            return $this->render('account/unsubscribe_info.html.twig', [
                'mail' => $mail,
                'hash' => $hash,
            ]);
        }

        return $this->render('account/unsubscribe_failure.html.twig');
    }

    #[Route(path: '/unsubscribe/{mail}/{hash}/confirm', name: 'unsubscribe-mail-confirm', methods: ['GET'])]
    public function unsubscribeMailConfirmAction(string $mail, string $hash, UnsubscribeHashGenerator $unsubscribeHashGenerator): Response
    {
        $repository = $this->getAccountRepository();
        $account = $repository->findOneBy([
            'mail' => $mail,
        ]);

        if ($account !== null && $unsubscribeHashGenerator->isValid($account->getUsername(), $hash)) {
            $account->setAllowMails(false);
            $repository->save($account);

            return $this->render('account/unsubscribe_success.html.twig');
        }

        return $this->render('account/unsubscribe_failure.html.twig');
    }

    /**
     * @throws \Symfony\Component\HttpKernel\Exception\NotFoundHttpException if no feedback recipient is configured
     */
    #[Route(path: '/feedback', name: 'feedback', methods: ['GET', 'POST'])]
    public function feedbackAction(Request $request, ?Account $account = null): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        if (empty($this->parameterBag->get('app.feedback_mail'))) {
            throw $this->createNotFoundException();
        }

        $form = $this->createForm(FeedbackType::class, null, [
            'action' => $this->generateUrl('feedback'),
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->accountMailer->sendCustomFeedbackToSystem($account, $this->parameterBag->get('app.feedback_mail'), $form->getData()['message']);
        }

        return $this->render('feedback.html.twig', [
            'form' => $form->createView(),
        ]);
    }
}

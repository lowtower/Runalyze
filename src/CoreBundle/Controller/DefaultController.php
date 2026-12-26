<?php

namespace Runalyze\Bundle\CoreBundle\Controller;

use Runalyze\Bundle\CoreBundle\Component\Account\ClientIpRateLimitKey;
use Runalyze\Bundle\CoreBundle\Component\Account\FirstAdministrator;
use Runalyze\Bundle\CoreBundle\Component\Account\Registration;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationNotFoundException;
use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\TrainingView;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\Distance;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Form\FeedbackType;
use Runalyze\Bundle\CoreBundle\Form\RegistrationType;
use Runalyze\Bundle\CoreBundle\Plugin\Panel\PanelRegistry;
use Runalyze\Bundle\CoreBundle\Plugin\Statistics\StatisticsRegistry;
use Runalyze\Bundle\CoreBundle\Repository\AccountRepository;
use Runalyze\Bundle\CoreBundle\Repository\TrainingRepository;
use Runalyze\Bundle\CoreBundle\Services\AccountMailer;
use Runalyze\Bundle\CoreBundle\Services\Activity\ActivityPresentationContextFactory;
use Runalyze\Bundle\CoreBundle\Services\Activity\ActivityShareMenu;
use Runalyze\Bundle\CoreBundle\Services\Activity\AgeGradeLookup;
use Runalyze\Bundle\CoreBundle\Services\Activity\SharedActivityUrlGenerator;
use Runalyze\Bundle\CoreBundle\Services\AjaxLoginResponseFactory;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;
use Runalyze\Bundle\CoreBundle\Services\Dashboard\DashboardStatisticsProvider;
use Runalyze\Bundle\CoreBundle\Services\Dashboard\DataBrowserFactory;
use Runalyze\Bundle\CoreBundle\Services\PluginInstallationManager;
use Runalyze\Bundle\CoreBundle\Services\PluginSettingsProvider;
use Runalyze\Bundle\CoreBundle\Services\UnsubscribeHashGenerator;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\RateLimit;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;
use Symfony\Contracts\Translation\TranslatorInterface;
use Throwable;

/**
 * @package Runalyze\Bundle\CoreBundle\Controller
 */
class DefaultController extends AbstractPluginsAwareController
{
    public function __construct(
        private readonly AccountRepository $accountRepository,
        private readonly TrainingRepository $trainingRepository,
        PluginInstallationManager $pluginInstallationManager,
        PluginSettingsProvider $pluginSettingsProvider,
        PanelRegistry $panelRegistry,
        private readonly AuthorizationCheckerInterface $authorizationChecker,
        private readonly AuthenticationUtils $authenticationUtils,
        private readonly AccountMailer $accountMailer,
        private readonly ConfigurationManager $configurationManager,
        StatisticsRegistry $statisticsRegistry,
        private readonly RequestStack $requestStack,
        private readonly ActivityShareMenu $shareMenu,
        private readonly SharedActivityUrlGenerator $sharedActivityUrls,
        private readonly AgeGradeLookup $ageGradeLookup,
        private readonly DataBrowserFactory $dataBrowserFactory,
        private readonly ActivityPresentationContextFactory $activityPresentationContextFactory,
        TranslatorInterface $translator
    ) {
        parent::__construct(
            $pluginInstallationManager,
            $pluginSettingsProvider,
            $panelRegistry,
            $statisticsRegistry,
            $translator
        );
    }

    /**
     * @throws Throwable if a dashboard plugin throws
     */
    #[Route(path: '/dashboard', name: 'dashboard', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function dashboardAction(Request $request, DashboardStatisticsProvider $dashboardStatisticsProvider, #[CurrentUser] Account $account): Response
    {
        return $this->renderDashboard($request, $dashboardStatisticsProvider, $account);
    }

    /**
     * @return array{navigation: string, content: string}
     * @throws NotFoundHttpException if the selected activity does not belong to the account
     */
    private function getDashboardStatisticsContent(
        DashboardStatisticsProvider $provider,
        Request $request,
        Account $account
    ): array {
        $statistics = $provider->getStatistics($request);

        if ($statistics->activityId !== null) {
            try {
                $context = $this->activityPresentationContextFactory->create($statistics->activityId, $account, ageGradeLookup: $this->ageGradeLookup->getLookup($account));
            } catch (ActivityPresentationNotFoundException $activityPresentationNotFoundException) {
                throw $this->createNotFoundException('Activity not found.', $activityPresentationNotFoundException);
            }

            $time = $context->activity()->timestamp();
            $trainingView = new TrainingView(
                $context,
                $this->translator,
                $this->shareMenu->templateData($context, $request),
                $this->trainingRepository->getIdOfPreviousActivityForAccount($account, $statistics->activityId, $time),
                $this->trainingRepository->getIdOfNextActivityForAccount($account, $statistics->activityId, $time)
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
    public function indexAction(Request $request, DashboardStatisticsProvider $dashboardStatisticsProvider, #[CurrentUser] ?Account $account = null): Response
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
    #[RateLimit(
        'registration_ip',
        key: ClientIpRateLimitKey::resolve(...),
        methods: ['POST']
    )]
    public function registerAction(
        Request $request,
        Registration $registration,
        ClockInterface $clock,
        FirstAdministrator $firstAdministrator,
        #[Autowire(param: 'app.user_can_register')]
        bool $canRegister,
        #[Autowire(param: 'app.user_disable_account_activation')]
        bool $disableAccountActivation
    ): Response {
        if (! $canRegister || $firstAdministrator->blocksPublicRegistration()) {
            return $this->render('register/disabled.html.twig');
        }

        $account = new Account($clock->now()->getTimestamp());
        $form = $this->createForm(RegistrationType::class, $account);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $registration->setAccount($account);

            $registration->setLocale($request->getLocale());
            $registration->setTimezoneByName((string) $form->get('textTimezone')->getData());

            if (! $disableAccountActivation) {
                $registration->requireAccountActivation();
            }

            $registration->setPassword($account->getPlainPassword());
            $account = $registration->registerAccount();

            if ($disableAccountActivation) {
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
        $user = $this->getUser();
        $mustConfirmPassword = $user instanceof Account && $this->authenticationUtils->getReAuthenticationAttribute() !== null;

        if (! $mustConfirmPassword && $this->authorizationChecker->isGranted('IS_AUTHENTICATED_FULLY')) {
            return $this->redirectToRoute('dashboard');
        }

        if ($request->isXmlHttpRequest()) {
            return $ajaxLoginResponseFactory->create($request);
        }

        $error = $this->authenticationUtils->getLastAuthenticationError();

        if ($mustConfirmPassword) {
            return $this->render('login/confirm_password.html.twig', [
                'error' => $error,
                'username' => $user->getUserIdentifier(),
                'remember_me' => $request->cookies->has('REMEMBERME'),
            ]);
        }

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
        $numUser = $this->accountRepository->getAmountOfActivatedUsers();
        $numDistance = (float) $this->trainingRepository->getAmountOfLoggedKilometers();

        return [
            'user' => $numUser,
            'distance' => new Distance($this->translator, $numDistance, $this->configurationManager->getList()->getGeneral()->getDistanceUnitSystem())->string(),
        ];
    }

    /**
     * @throws Throwable if a dashboard plugin throws
     */
    private function renderDashboard(Request $request, DashboardStatisticsProvider $dashboardStatisticsProvider, ?Account $account): Response
    {
        if (! $account instanceof Account || $account->getId() === null) {
            throw $this->createAccessDeniedException();
        }

        $dataBrowserContent = $this->renderView('my/data_browser.html.twig', $this->dataBrowserFactory->create($account, $request->query->all())->templateData($this->sharedActivityUrls));

        $panelsContent = $this->getResponseForAllEnabledPanels($request, $account)
            ->getContent();
        $dashboardStatistics = $this->getDashboardStatisticsContent($dashboardStatisticsProvider, $request, $account);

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
    #[IsGranted('ROLE_USER')]
    public function indexPhpAction(Request $request, DashboardStatisticsProvider $dashboardStatisticsProvider, #[CurrentUser] Account $account): Response|RedirectResponse
    {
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
        $account = $this->accountRepository->findOneBy([
            'mail' => $mail,
        ]);

        if ($account instanceof Account && $unsubscribeHashGenerator->isValid($account->getUsername(), $hash)) {
            return $this->render('account/unsubscribe_info.html.twig', [
                'mail' => $mail,
                'hash' => $hash,
            ]);
        }

        return $this->render('account/unsubscribe_failure.html.twig');
    }

    #[Route(path: '/unsubscribe/{mail}/{hash}/confirm', name: 'unsubscribe-mail-confirm', methods: ['POST'])]
    public function unsubscribeMailConfirmAction(string $mail, string $hash, UnsubscribeHashGenerator $unsubscribeHashGenerator): Response
    {
        $account = $this->accountRepository->findOneBy([
            'mail' => $mail,
        ]);

        if ($account instanceof Account && $unsubscribeHashGenerator->isValid($account->getUsername(), $hash)) {
            $account->setAllowMails(false);
            $this->accountRepository->save($account);

            return $this->render('account/unsubscribe_success.html.twig');
        }

        return $this->render('account/unsubscribe_failure.html.twig');
    }

    /**
     * @throws \Symfony\Component\HttpKernel\Exception\NotFoundHttpException if no feedback recipient is configured
     */
    #[Route(path: '/feedback', name: 'feedback', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_USER')]
    public function feedbackAction(
        Request $request,
        #[Autowire(param: 'app.feedback_mail')]
        string $feedbackMail,
        #[CurrentUser]
        Account $account
    ): Response {
        if (empty($feedbackMail)) {
            throw $this->createNotFoundException();
        }

        $form = $this->createForm(FeedbackType::class, null, [
            'action' => $this->generateUrl('feedback'),
        ]);

        $form->handleRequest($request);

        $message = $form->isSubmitted() && $form->isValid() ? $form->get('message')->getData() : null;

        if (is_string($message)) {
            $this->accountMailer->sendCustomFeedbackToSystem($account, $feedbackMail, $message);
        }

        return $this->render('feedback.html.twig', [
            'form' => $form->createView(),
        ]);
    }
}

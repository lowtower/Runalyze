<?php

declare(strict_types=1);

namespace App\Controller;

use App\Component\Account\ClientIpRateLimitKey;
use App\Component\Account\FirstAdministrator;
use App\Component\Account\Registration;
use App\Component\Activity\Value\Distance;
use App\Entity\Account;
use App\Form\FeedbackType;
use App\Form\RegistrationType;
use App\Repository\AccountRepository;
use App\Repository\TrainingRepository;
use App\Services\AccountMailer;
use App\Services\AjaxLoginResponseFactory;
use App\Services\Configuration\ConfigurationManager;
use App\Services\UnsubscribeHashGenerator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\RateLimit;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @package App\Controller
 */
class DefaultController extends AbstractController
{
    public function __construct(
        private readonly AccountRepository $accountRepository,
        private readonly TrainingRepository $trainingRepository,
        private readonly AuthorizationCheckerInterface $authorizationChecker,
        private readonly AuthenticationUtils $authenticationUtils,
        private readonly AccountMailer $accountMailer,
        private readonly ConfigurationManager $configurationManager,
        private readonly ClockInterface $clock,
        private readonly TranslatorInterface $translator
    ) {}

    #[Route(path: '/{_locale}/register', name: 'register', methods: ['GET', 'POST'])]
    #[RateLimit(
        'registration_ip',
        key: ClientIpRateLimitKey::resolve(...),
        methods: ['POST']
    )]
    public function registerAction(
        Request $request,
        Registration $registration,
        FirstAdministrator $firstAdministrator,
        #[Autowire(param: 'app.user_can_register')]
        bool $canRegister,
        #[Autowire(param: 'app.user_disable_account_activation')]
        bool $disableAccountActivation
    ): Response {
        if (! $canRegister || $firstAdministrator->blocksPublicRegistration()) {
            return $this->render('register/disabled.html.twig');
        }

        $account = new Account($this->clock->now()->getTimestamp());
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
            $this->addFlash('success', $this->translator->trans('Thanks for sharing your thoughts!'));

            return $this->redirectToRoute('feedback', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render('feedback.html.twig', [
            'form' => $form,
        ]);
    }
}

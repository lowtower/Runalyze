<?php

declare(strict_types=1);

namespace App\Controller;

use App\Component\Account\FirstAdministrator;
use App\Component\Installation\ApplicationInstaller;
use App\Component\Installation\InstallationFailed;
use App\Component\Installation\InstallationReport;
use App\Component\Installation\InstallationRequirements;
use App\Console\AnsiToHtmlConverter;
use App\Console\InstallationOutput;
use App\Entity\Account;
use App\Form\FirstAdministratorType;
use SensitiveParameter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

final class InstallController extends AbstractController
{
    private const string SESSION_SUCCESSFUL = 'installer/successful';

    private const string SESSION_OUTPUT = 'installer/output';

    public function __construct(
        private readonly ApplicationInstaller $installer,
        private readonly FirstAdministrator $firstAdministrator,
        private readonly InstallationRequirements $requirements,
        private readonly ClockInterface $clock,
        private readonly TranslatorInterface $translator,
    ) {}

    #[Route(path: '/install', name: 'install', methods: ['GET'], condition: "env('UPDATE_DISABLED') == 'no'")]
    public function installAction(Request $request): Response
    {
        if ($request->getSession()->has(self::SESSION_SUCCESSFUL)) {
            return $this->redirectToRoute('install_finish');
        }

        $this->requireFreshSetup();

        return $this->render('system/install.html.twig', [
            'form' => $this->createSetupForm(new Account($this->clock->now()->getTimestamp())),
        ]);
    }

    #[Route(path: '/install/start', name: 'install_start', defaults: [
        '_runalyze_profile' => false,
    ], methods: ['POST'], condition: "env('UPDATE_DISABLED') == 'no'")]
    public function startAction(Request $request): Response
    {
        $session = $request->getSession();
        if ($session->has(self::SESSION_SUCCESSFUL)) {
            return $this->redirectToRoute('install_finish');
        }

        $this->requireFreshSetup();
        $account = new Account($this->clock->now()->getTimestamp());
        $form = $this->createSetupForm($account)->handleRequest($request);

        if (! $form->isSubmitted()) {
            return $this->redirectToRoute('install');
        }

        $output = new BufferedOutput(BufferedOutput::VERBOSITY_NORMAL, true);
        if ($form->isValid()) {
            $secret = $form->get('setupSecret')->getData();
            if (! is_string($secret) || ! $this->firstAdministrator->matchesSetupSecret($secret)) {
                $form->addError(new FormError($this->translator->trans('The setup key is invalid.')));
            } elseif (! $this->firstAdministrator->acceptsCredentials($account)) {
                $form->addError(new FormError($this->translator->trans('The administrator credentials are invalid.')));
            } elseif ($this->install($account, $request->getLocale(), $output)) {
                $session->set(self::SESSION_SUCCESSFUL, true);
                $session->set(self::SESSION_OUTPUT, $output->fetch());

                return $this->redirectToRoute('install_finish');
            } else {
                $form->addError(new FormError($this->translator->trans('The installation could not be completed.')));
            }
        }

        return $this->render('system/install.html.twig', [
            'form' => $form,
            'output' => AnsiToHtmlConverter::convert($output->fetch()),
        ]);
    }

    #[Route(path: '/install/finish', name: 'install_finish', methods: ['GET'], condition: "env('UPDATE_DISABLED') == 'no'")]
    public function finishAction(Request $request): Response
    {
        if (! $request->getSession()->has(self::SESSION_SUCCESSFUL)) {
            return $this->redirectToRoute('install');
        }

        return $this->render('system/install.html.twig', [
            'output' => AnsiToHtmlConverter::convert($request->getSession()->get(self::SESSION_OUTPUT, '')),
            'installationSuccessful' => true,
        ]);
    }

    /**
     * @return FormInterface<Account>
     */
    private function createSetupForm(Account $account): FormInterface
    {
        return $this->createForm(FirstAdministratorType::class, $account, [
            'action' => $this->generateUrl('install_start'),
        ]);
    }

    /**
     * @throws NotFoundHttpException if the one-time setup is unavailable
     * @throws ServiceUnavailableHttpException if the database cannot be inspected
     */
    private function requireFreshSetup(): void
    {
        if (! $this->firstAdministrator->isWebSetupEnabled()) {
            throw $this->createNotFoundException('The first installation is unavailable.');
        }

        try {
            if (! $this->firstAdministrator->isPending() && ! $this->requirements->hasUnusedPrefix()) {
                throw $this->createNotFoundException('The first installation is unavailable.');
            }
        } catch (InstallationFailed $failure) {
            throw new ServiceUnavailableHttpException(message: $failure->getMessage(), previous: $failure, code: $failure->getCode());
        }
    }

    private function install(#[SensitiveParameter] Account $account, string $locale, BufferedOutput $output): bool
    {
        try {
            $plan = $this->installer->plan();
            if ($plan->report instanceof InstallationReport) {
                InstallationOutput::writeRequirements($output, $plan->report);
            }
            $this->installer->install($plan, $account, $locale);
        } catch (InstallationFailed $failure) {
            $output->writeln('<error>' . $failure->getMessage() . '</error>');

            return false;
        }

        $output->writeln('<info>The first administrator is ready to sign in.</info>');

        return true;
    }
}

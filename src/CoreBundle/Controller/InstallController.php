<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Controller;

use Runalyze\Bundle\CoreBundle\Component\Account\FirstAdministrator;
use Runalyze\Bundle\CoreBundle\Console\Formatter\HtmlOutputFormatter;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Form\FirstAdministratorType;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Console\Input\StringInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Routing\Attribute\Route;

final class InstallController extends AbstractController
{
    private const string SESSION_SUCCESSFUL = 'installer/successful';

    private const string SESSION_OUTPUT = 'installer/output';

    public function __construct(
        private readonly KernelInterface $kernel,
        private readonly FirstAdministrator $firstAdministrator,
        private readonly ClockInterface $clock,
    ) {}

    #[Route(path: '/install', name: 'install', methods: ['GET'], condition: "'%app.update_disabled%' == 'no'")]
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
    ], methods: ['POST'], condition: "'%app.update_disabled%' == 'no'")]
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

        $output = new BufferedOutput(BufferedOutput::VERBOSITY_NORMAL, true, new HtmlOutputFormatter(true));
        if ($form->isValid()) {
            $secret = $form->get('setupSecret')->getData();
            if (! is_string($secret) || ! $this->firstAdministrator->matchesSetupSecret($secret)) {
                $form->addError(new FormError('The setup key is invalid.'));
            } elseif (! $this->firstAdministrator->acceptsCredentials($account)) {
                $form->addError(new FormError('The administrator credentials are invalid.'));
            } elseif ($this->prepareInstallation($output) && $this->firstAdministrator->create($account, $request->getLocale())) {
                $session->set(self::SESSION_SUCCESSFUL, true);
                $session->set(self::SESSION_OUTPUT, $output->fetch());

                return $this->redirectToRoute('install_finish');
            } else {
                $form->addError(new FormError('The installation could not be completed.'));
            }
        }

        return $this->render('system/install.html.twig', [
            'form' => $form,
            'output' => $output->fetch(),
        ]);
    }

    #[Route(path: '/install/finish', name: 'install_finish', methods: ['GET'], condition: "'%app.update_disabled%' == 'no'")]
    public function finishAction(Request $request): Response
    {
        if (! $request->getSession()->has(self::SESSION_SUCCESSFUL)) {
            return $this->redirectToRoute('install');
        }

        return $this->render('system/install.html.twig', [
            'output' => $request->getSession()->get(self::SESSION_OUTPUT, ''),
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

    private function requireFreshSetup(): void
    {
        if (! $this->firstAdministrator->isWebSetupEnabled()
            || (! $this->firstAdministrator->isPending() && ! $this->firstAdministrator->hasEmptyDatabase())) {
            throw $this->createNotFoundException('The first installation is unavailable.');
        }
    }

    private function prepareInstallation(BufferedOutput $output): bool
    {
        if (! $this->firstAdministrator->isPending()
            && ($this->runInstallerCommand('runalyze:install:check', $output) !== 0
                || $this->runInstallerCommand('runalyze:install:database --prepare-admin', $output) !== 0)) {
            return false;
        }

        return $this->runInstallerCommand('runalyze:install:filesystem', $output) === 0;
    }

    private function runInstallerCommand(string $commandLine, BufferedOutput $output): int
    {
        $app = new Application($this->kernel);
        $app->setAutoExit(false);

        $input = new StringInput($commandLine);
        $input->setInteractive(false);

        $previousShellVerbosity = getenv('SHELL_VERBOSITY');
        putenv('SHELL_VERBOSITY=0');

        try {
            return $app->run($input, $output);
        } finally {
            putenv($previousShellVerbosity === false ? 'SHELL_VERBOSITY' : 'SHELL_VERBOSITY=' . $previousShellVerbosity);
        }
    }
}

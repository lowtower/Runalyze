<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Controller;

use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * @author Hannes Christiansen <hannes@runalyze.de>
 * @author Michael Pohl <michael@runalyze.de>
 * @package Runalyze\Bundle\CoreBundle\Controller
 */
#[IsGranted(new Expression("is_granted('ROLE_ADMIN') and is_granted('IS_AUTHENTICATED_FULLY') and not is_granted('IS_IMPERSONATOR')"))]
class UpdateController extends AbstractController
{
    public function __construct(
        private readonly KernelInterface $kernel
    ) {}

    #[Route(path: '/update', name: 'update', methods: ['GET'], condition: "'%app.update_disabled%' == 'no'")]
    public function updateAction(string $entity_manager = 'default'): Response
    {
        $output = new BufferedOutput();
        $this->runCommand(new ArrayInput([
            'command' => 'doctrine:migrations:status',
            '--em' => $entity_manager,
        ]), $output);

        $content = $output->fetch();

        $updateAvailable = true;
        if (substr_count($content, 'Already at latest version') === 1) {
            $updateAvailable = false;
        }

        return $this->render('system/update.html.twig', [
            'updateAvailable' => $updateAvailable,
            'migrationDump' => $content,
        ]);
    }

    #[Route(path: '/update/start', name: 'update_start', methods: ['POST'], condition: "'%app.update_disabled%' == 'no'")]
    public function updateStartAction(Request $request, LockFactory $lockFactory): Response
    {
        if (! $this->isCsrfTokenValid('database-update', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        $lock = $lockFactory->createLock('runalyze-database-update');
        if (! $lock->acquire()) {
            return $this->render('system/update_start.html.twig', [
                'migrationStatus' => 'running',
                'migrationDump' => '',
            ], new Response(status: Response::HTTP_CONFLICT));
        }

        try {
            $output = new BufferedOutput();
            $result = $this->runCommand(new ArrayInput([
                'command' => 'doctrine:migrations:migrate',
                '--no-interaction',
            ]), $output);
            $content = $output->fetch();

            if ($result === Command::SUCCESS && $this->kernel->getEnvironment() === 'prod') {
                $this->runCommand(new ArrayInput([
                    'command' => 'cache:clear',
                    '--env' => 'prod',
                    '--no-warmup' => true,
                ]), $output);
            }
        } finally {
            $lock->release();
        }

        $migrationStatus = match (true) {
            str_contains($content, 'Could not find any migrations to execute.'), str_contains($content, 'No migrations to execute.') => 'uptodate',
            $result === Command::SUCCESS => 'executed',
            default => false,
        };

        return $this->render('system/update_start.html.twig', [
            'migrationStatus' => $migrationStatus,
            'migrationDump' => $content . $output->fetch(),
        ]);
    }

    private function runCommand(ArrayInput $input, BufferedOutput $output): int
    {
        $application = new Application($this->kernel);
        $application->setAutoExit(false);

        $previousShellVerbosity = $_ENV['SHELL_VERBOSITY'] ?? null;
        $_ENV['SHELL_VERBOSITY'] = '0';
        try {
            return $application->run($input, $output);
        } finally {
            if ($previousShellVerbosity === null) {
                unset($_ENV['SHELL_VERBOSITY']);
            } else {
                $_ENV['SHELL_VERBOSITY'] = $previousShellVerbosity;
            }
        }
    }
}

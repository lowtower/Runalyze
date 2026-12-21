<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Controller;

use Runalyze\Bundle\CoreBundle\Console\ConsoleCommandRunner;
use Runalyze\Bundle\CoreBundle\Security\AdministrationVoter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * @author Hannes Christiansen <hannes@runalyze.de>
 * @author Michael Pohl <michael@runalyze.de>
 * @package Runalyze\Bundle\CoreBundle\Controller
 */
#[IsGranted(AdministrationVoter::ACCESS)]
class UpdateController extends AbstractController
{
    public function __construct(
        private readonly ConsoleCommandRunner $commandRunner,
        #[Autowire(param: 'kernel.environment')]
        private readonly string $environment,
    ) {}

    #[Route(path: '/update', name: 'update', methods: ['GET'], condition: "'%app.update_disabled%' == 'no'")]
    public function updateAction(string $entity_manager = 'default'): Response
    {
        $output = new BufferedOutput();
        $this->commandRunner->run(new ArrayInput([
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
            $result = $this->commandRunner->run(new ArrayInput([
                'command' => 'doctrine:migrations:migrate',
            ]), $output);
            $content = $output->fetch();

            if ($result === Command::SUCCESS && $this->environment === 'prod') {
                $this->commandRunner->run(new ArrayInput([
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
}

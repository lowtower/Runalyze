<?php

declare(strict_types=1);

namespace App\Controller;

use App\Component\Installation\ApplicationUpdater;
use App\Security\AdministrationVoter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * @author Hannes Christiansen <hannes@runalyze.de>
 * @author Michael Pohl <michael@runalyze.de>
 * @package App\Controller
 */
#[IsGranted(AdministrationVoter::ACCESS)]
class UpdateController extends AbstractController
{
    public function __construct(
        private readonly ApplicationUpdater $updater,
        #[Autowire(param: 'kernel.environment')]
        private readonly string $environment,
    ) {}

    #[Route(path: '/update', name: 'update', methods: ['GET'], condition: "env('UPDATE_DISABLED') == 'no'")]
    public function updateAction(string $entity_manager = 'default'): Response
    {
        $output = new BufferedOutput();
        $result = $this->updater->status($output, $entity_manager);

        $content = $output->fetch();

        $updateAvailable = true;
        if ($result === Command::SUCCESS && substr_count($content, 'Already at latest version') === 1) {
            $updateAvailable = false;
        }

        return $this->render('system/update.html.twig', [
            'updateAvailable' => $updateAvailable,
            'migrationDump' => $content,
        ]);
    }

    #[Route(path: '/update/start', name: 'update_start', methods: ['POST'], condition: "env('UPDATE_DISABLED') == 'no'")]
    public function updateStartAction(Request $request): Response
    {
        if (! $this->isCsrfTokenValid('database-update', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        $output = new BufferedOutput();
        $result = $this->updater->update($output, $this->environment === 'prod');
        if ($result === null) {
            return $this->render('system/update_start.html.twig', [
                'migrationStatus' => 'running',
                'migrationDump' => '',
            ], new Response(status: Response::HTTP_CONFLICT));
        }

        $content = $output->fetch();
        $migrationStatus = match (true) {
            $result !== Command::SUCCESS => false,
            str_contains($content, 'Already at the latest version') => 'uptodate',
            default => 'executed',
        };

        return $this->render('system/update_start.html.twig', [
            'migrationStatus' => $migrationStatus,
            'migrationDump' => $content,
        ]);
    }
}

<?php

namespace App\Controller\Tools;

use App\Component\Tool\Backup\FilenameHandler;
use App\Entity\Account;
use App\Form\Tools\BackupExportType;
use App\Message\BackupGenerationMessage;
use App\Repository\RouteRepository;
use App\Repository\TrainingRepository;
use LogicException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Finder\Finder;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
class BackupToolController extends AbstractController
{
    public function __construct(
        private readonly RouteRepository $routeRepository,
        private readonly TrainingRepository $trainingRepository,
        #[Autowire(param: 'app.data_directory')]
        private readonly string $dataDirectory,
        private readonly MessageBusInterface $messageBus,
        private readonly RequestStack $requestStack
    ) {}

    protected function getPathToBackupFiles(): string
    {
        return $this->dataDirectory . '/backup-tool/backup/';
    }

    /**
     * @throws LogicException if the current session is not a flash-bag-capable Session instance
     */
    private function getFlashBagAwareSession(): Session
    {
        $session = $this->requestStack->getSession();

        if (! $session instanceof Session) {
            throw new LogicException(sprintf('Expected an instance of %s, got %s.', Session::class, get_debug_type($session)));
        }

        return $session;
    }

    #[Route(path: '/tools/backup/download/{filename}', name: 'tools-backup-download', requirements: [
        'filename' => \Symfony\Component\Routing\Requirement\Requirement::CATCH_ALL,
    ], methods: ['GET'])]
    #[Route(path: '/my/tools/backup/download/{filename}', name: 'tools-backup-download-legacy-path', requirements: [
        'filename' => \Symfony\Component\Routing\Requirement\Requirement::CATCH_ALL,
    ], methods: ['GET'])]
    public function downloadBackupAction(string $filename, #[CurrentUser] Account $account): BinaryFileResponse
    {
        $fileSystem = new Filesystem();
        $fileHandler = new FilenameHandler($account->requireId());
        $filePath = $this->getPathToBackupFiles();
        $internalFilename = $fileHandler->transformPublicToInternalFilename($filename);

        if (! $fileHandler->validateInternalFilename($internalFilename)) {
            throw $this->createAccessDeniedException();
        }

        if (! $fileSystem->exists($filePath . $internalFilename)) {
            throw $this->createNotFoundException();
        }

        $response = new BinaryFileResponse($filePath . $internalFilename);
        $response->trustXSendfileTypeHeader();
        $response->setContentDisposition(
            ResponseHeaderBag::DISPOSITION_ATTACHMENT,
            $filename,
            (string) iconv('UTF-8', 'ASCII//TRANSLIT', $filename)
        );

        return $response;
    }

    /**
     * @throws TooManyRequestsHttpException if the account's backup generation quota is exhausted
     */
    #[Route(path: '/tools/backup', name: 'tools-backup', methods: ['GET', 'POST'])]
    #[Route(path: '/my/tools/backup', name: 'tools-backup-legacy-path', methods: ['GET', 'POST'])]
    public function backupAction(
        Request $request,
        #[Target('backup_generation_account')]
        RateLimiterFactoryInterface $limiter,
        #[CurrentUser]
        Account $account
    ): RedirectResponse|Response {
        $form = $this->createForm(BackupExportType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $limit = $limiter->create((string) $account->getId())->consume();

            if (! $limit->isAccepted()) {
                throw new TooManyRequestsHttpException(gmdate('D, d M Y H:i:s', $limit->getRetryAfter()->getTimestamp()) . ' GMT');
            }

            $this->messageBus->dispatch(new BackupGenerationMessage(
                $account->requireId(),
                $form->get('fileFormat')->getData()
            ));

            // The template only checks whether this flash message is present, never its value.
            $this->addFlash('runalyze.backupjob.created', true);

            return $this->redirectToRoute('tools-backup');
        }

        $lockedRoutes = $this->routeRepository->accountHasLockedRoutes($account);
        $hasLockedTrainings = $this->trainingRepository->accountHasLockedTrainings($account);

        $fileHandler = new FilenameHandler($account->requireId());
        $finder = new Finder();
        $finder
            ->files()
            ->in($this->getPathToBackupFiles())
            ->filter(fn (\SplFileInfo $file): bool => $fileHandler->validateInternalFilename($file->getFilename()))
            ->sort(fn (\SplFileInfo $a, \SplFileInfo $b): int => $b->getMTime() - $a->getMTime());

        return $this->render('tools/backup/export.html.twig', [
            'backupjobWasCreated' => $this->getFlashBagAwareSession()
                ->getFlashBag()
                ->get('runalyze.backupjob.created'),
            'hasFiles' => $finder->count() > 0,
            'files' => $finder->getIterator(),
            'hasLocks' => ($lockedRoutes || $hasLockedTrainings),
            'form' => $form->createView(),
        ]);
    }
}

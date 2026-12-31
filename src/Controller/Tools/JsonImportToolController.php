<?php

declare(strict_types=1);

namespace App\Controller\Tools;

use App\Component\Tool\Backup\FilenameHandler;
use App\Component\Tool\Backup\JsonBackupAnalyzer;
use App\Component\Tool\Backup\JsonImporter;
use App\Component\Tool\UploadFilename;
use App\Entity\Account;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DbalException;
use Doctrine\DBAL\Exception\ConnectionException;
use Doctrine\DBAL\Exception\RetryableException;
use InvalidArgumentException;
use JsonException;
use Psr\Log\LoggerInterface;
use SplFileInfo;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[IsGranted('ROLE_USER')]
class JsonImportToolController extends AbstractController
{
    public function __construct(
        #[Autowire(param: 'app.data_directory')]
        private readonly string $dataDirectory,
        #[Autowire(param: 'app.database_prefix')]
        private readonly string $databasePrefix,
        #[Autowire(param: 'RUNALYZE_VERSION')]
        private readonly string $runalyzeVersion,
        private readonly Filesystem $filesystem,
        private readonly LoggerInterface $logger,
        private readonly TranslatorInterface $translator,
        private readonly Connection $connection,
        private readonly ClockInterface $clock
    ) {}

    protected function getImportFilePath(): string
    {
        return $this->dataDirectory . '/backup-tool/import/';
    }

    private function getStoredImportFilename(SessionInterface $session, Account $account): ?string
    {
        $filename = $session->get('json-import.file');
        if (
            ! is_string($filename)
            || UploadFilename::fromClientOriginalName($filename) !== $filename
            || ! str_starts_with($filename, $account->getId() . '-import-')
            || ! FilenameHandler::validateImportFileExtension($filename)
        ) {
            return null;
        }

        $path = $this->getImportFilePath() . $filename;

        return is_file($path) && ! is_link($path) ? $filename : null;
    }

    /**
     * @throws AccessDeniedException if the CSRF token is invalid
     */
    #[Route(path: '/tools/backup-import/upload', name: 'tools-backup-json-upload', methods: ['POST'])]
    public function backupUploadAction(Request $request, #[CurrentUser] Account $account): Response
    {
        $error = $this->storeUploadedBackup($request, $account);

        // Only the button for browsers without JavaScript sends this field.
        if ($request->request->has('submit')) {
            if ($error === null) {
                return $this->redirectToRoute('tools-backup-json-import', status: Response::HTTP_SEE_OTHER);
            }

            $this->addFlash('error', $error);

            return $this->redirectToRoute('tools-backup-json', status: Response::HTTP_SEE_OTHER);
        }

        return $this->json($error === null ? [
            'success' => true,
        ] : [
            'error' => $error,
        ]);
    }

    /**
     * @return ?string the translated error or null on success
     * @throws AccessDeniedException if the CSRF token is invalid
     */
    private function storeUploadedBackup(Request $request, Account $account): ?string
    {
        $backupFile = $request->files->get('file');

        if (! $backupFile instanceof UploadedFile) {
            return $this->translator->trans('File upload did not work.');
        }

        if (! $this->isCsrfTokenValid('backup-upload', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        $filename = UploadFilename::fromClientOriginalName($backupFile->getClientOriginalName());

        if ($filename === null) {
            return $this->translator->trans('Invalid file name.');
        }

        if (! FilenameHandler::validateImportFileExtension($filename)) {
            return $this->translator->trans('Wrong file extension.');
        }

        // The original client filename must never be used as a storage path:
        // it is fully user-controlled (including path components) and could
        // collide with another account's pending import in the shared import
        // directory. Uploads are stored under a server-generated,
        // account-prefixed filename instead.
        $filename = new FilenameHandler($account->requireId(), $this->clock)->generateImportFilename();

        try {
            $backupFile->move($this->getImportFilePath(), $filename);
        } catch (FileException $exception) {
            $this->logger->error('Backup upload failed.', [
                'exception' => $exception,
            ]);

            return $this->translator->trans('Moving file did not work.');
        }

        $session = $request->getSession();
        $previous = $this->getStoredImportFilename($session, $account);
        $session->set('json-import.file', $filename);
        if ($previous !== null && $previous !== $filename) {
            $this->removeImportFile($this->getImportFilePath() . $previous);
        }

        return null;
    }

    /**
     * @throws AccessDeniedException
     */
    #[Route(path: '/tools/backup-import/import', name: 'tools-backup-json-import', methods: ['GET', 'POST'])]
    public function backupImportAction(Request $request, #[CurrentUser] Account $account): Response
    {
        $session = $request->getSession();
        $filename = $this->getStoredImportFilename($session, $account);

        if ($filename === null) {
            return $this->redirectToRoute('tools-backup-json');
        }

        $filePath = $this->getImportFilePath();
        $fileInfo = new SplFileInfo($filePath . $filename);
        $analyzer = new JsonBackupAnalyzer($filePath . $filename, $this->runalyzeVersion);

        if (! $analyzer->fileIsOkay()) {
            $session->remove('json-import.file');

            return $this->renderBadBackup($filePath . $filename, $analyzer);
        }

        return $this->render('tools/backup/import_form.html.twig', [
            'file' => $fileInfo,
            'num_activities' => $analyzer->count('runalyze_training'),
            'num_body_values' => $analyzer->count('runalyze_user'),
        ]);
    }

    /**
     * @throws AccessDeniedException
     * @throws AccessDeniedHttpException
     * @throws ConnectionException if the database is not available
     * @throws RetryableException if the import can be tried again with the same file
     */
    #[Route(path: '/tools/backup-import/import/do', name: 'tools-backup-json-import-do', methods: ['POST'])]
    public function backupImportDoAction(Request $request, #[CurrentUser] Account $account): Response
    {
        $session = $request->getSession();
        $filename = $this->getStoredImportFilename($session, $account);

        if ($filename === null) {
            return $this->redirectToRoute('tools-backup-json');
        }

        if (! $this->isCsrfTokenValid('backup-import-' . $filename, $request->request->getString('_token'))) {
            throw new AccessDeniedHttpException();
        }

        $overwriteConfig = $request->request->getBoolean('overwrite_config');
        $overwriteDataset = $request->request->getBoolean('overwrite_dataset');
        $overwritePlugins = $request->request->getBoolean('overwrite_plugin');
        $deleteActivities = $request->request->getBoolean('delete_trainings');
        $deleteBodyValues = $request->request->getBoolean('delete_user_data');

        $filePath = $this->getImportFilePath();
        $analyzer = new JsonBackupAnalyzer($filePath . $filename, $this->runalyzeVersion);

        if (! $analyzer->fileIsOkay()) {
            $session->remove('json-import.file');

            return $this->renderBadBackup($filePath . $filename, $analyzer);
        }

        $importer = new JsonImporter(
            $filePath . $filename,
            $this->connection,
            $account->requireId(),
            $this->databasePrefix,
            $this->translator
        );

        $importer->enableOverwritingConfig($overwriteConfig);
        $importer->enableOverwritingDataset($overwriteDataset);
        $importer->enableOverwritingPlugins($overwritePlugins);

        try {
            $importer->importData(
                deleteActivities: $deleteActivities,
                deleteBodyValues: $deleteBodyValues,
                synchronizeConfiguration: true
            );
        } catch (ConnectionException|RetryableException $exception) {
            throw $exception;
        } catch (DbalException|InvalidArgumentException|JsonException $exception) {
            $this->logger->error('Backup import failed.', [
                'exception' => $exception,
            ]);
            $session->remove('json-import.file');

            return $this->renderBadBackup($filePath . $filename, $analyzer);
        }

        $session->remove('json-import.file');
        $this->removeImportFile($filePath . $filename);

        if ($request->isXmlHttpRequest()) {
            return $this->renderUploadForm($importer->results());
        }

        $this->addFlash('backup_import.results', $importer->results());

        return $this->redirectToRoute('tools-backup-json', status: Response::HTTP_SEE_OTHER);
    }

    private function removeImportFile(string $path): void
    {
        try {
            $this->filesystem->remove($path);
        } catch (IOException $exception) {
            $this->logger->warning('Backup upload could not be removed.', [
                'exception' => $exception,
            ]);
        }
    }

    private function renderBadBackup(string $filename, JsonBackupAnalyzer $analyzer): Response
    {
        $this->removeImportFile($filename);

        return $this->render('tools/backup/import_bad_file.html.twig', [
            'file' => new SplFileInfo($filename),
            'versionIsOkay' => $analyzer->versionIsOkay(),
            'runalyzeVersion' => $this->runalyzeVersion,
            'runalyzeVersionFile' => $analyzer->fileVersion(),
        ]);
    }

    #[Route(path: '/tools/backup-import', name: 'tools-backup-json', methods: ['GET'])]
    public function uploadFormAction(Request $request): Response
    {
        $session = $request->getSession();

        return $this->renderUploadForm($session instanceof FlashBagAwareSessionInterface
            ? $session->getFlashBag()->get('backup_import.results')[0] ?? null
            : null);
    }

    /**
     * @param ?list<array{label: string, deleted: int, updated: int, inserted: int}> $results
     */
    private function renderUploadForm(?array $results): Response
    {
        return $this->render('tools/backup/upload_form.html.twig', [
            'runalyzeVersion' => $this->runalyzeVersion,
            'results' => $results,
        ]);
    }
}

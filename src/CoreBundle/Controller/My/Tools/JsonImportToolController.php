<?php

namespace Runalyze\Bundle\CoreBundle\Controller\My\Tools;

use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Runalyze\Bundle\CoreBundle\Component\Tool\Backup\FilenameHandler;
use Runalyze\Bundle\CoreBundle\Component\Tool\Backup\JsonBackupAnalyzer;
use Runalyze\Bundle\CoreBundle\Component\Tool\Backup\JsonImporter;
use Runalyze\Bundle\CoreBundle\Component\Tool\UploadFilename;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Services\LegacyCache;
use SplFileInfo;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route(path: '/my/tools/backup-import')]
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
        private readonly Connection $connection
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
     * @throws AccessDeniedException
     */
    #[Route(path: '/upload', name: 'tools-backup-json-upload', methods: ['GET', 'POST'])]
    public function backupUploadAction(Request $request, ?Account $account = null): JsonResponse
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        if (! $account instanceof Account) {
            throw $this->createAccessDeniedException();
        }

        $backupFile = $request->files->get('qqfile');

        if (! $backupFile instanceof UploadedFile) {
            return $this->json([
                'error' => 'File upload did not work.',
            ]);
        }

        $filename = UploadFilename::fromClientOriginalName($backupFile->getClientOriginalName());

        if ($filename === null) {
            return $this->json([
                'error' => 'Invalid file name.',
            ]);
        }

        if (! FilenameHandler::validateImportFileExtension($filename)) {
            return $this->json([
                'error' => 'Wrong file extension.',
            ]);
        }

        // The original client filename must never be used as a storage path:
        // it is fully user-controlled (including path components) and could
        // collide with another account's pending import in the shared import
        // directory. Uploads are stored under a server-generated,
        // account-prefixed filename instead.
        $filename = new FilenameHandler($account->getId())->generateImportFilename();

        try {
            $backupFile->move($this->getImportFilePath(), $filename);
        } catch (FileException $exception) {
            $this->logger->error('Backup upload failed.', [
                'exception' => $exception,
            ]);

            return $this->json([
                'error' => 'Moving file did not work.',
            ]);
        }

        $session = $request->getSession();
        $previous = $this->getStoredImportFilename($session, $account);
        $session->set('json-import.file', $filename);
        if ($previous !== null && $previous !== $filename) {
            $this->removeImportFile($this->getImportFilePath() . $previous);
        }

        return $this->json([
            'success' => true,
        ]);
    }

    /**
     * @throws AccessDeniedException
     */
    #[Route(path: '/import', name: 'tools-backup-json-import', methods: ['GET', 'POST'])]
    public function backupImportAction(Request $request, ?Account $account = null): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        if (! $account instanceof Account) {
            throw $this->createAccessDeniedException();
        }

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
     */
    #[Route(path: '/import/do', name: 'tools-backup-json-import-do', methods: ['POST'])]
    public function backupImportDoAction(Request $request, LegacyCache $legacyCache, ?Account $account = null): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        if (! $account instanceof Account) {
            throw $this->createAccessDeniedException();
        }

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
            $account->getId(),
            $this->databasePrefix,
            $this->translator,
            $legacyCache
        );

        $importer->enableOverwritingConfig($overwriteConfig);
        $importer->enableOverwritingDataset($overwriteDataset);
        $importer->enableOverwritingPlugins($overwritePlugins);
        $importer->importData(
            deleteActivities: $deleteActivities,
            deleteBodyValues: $deleteBodyValues,
            synchronizeConfiguration: true
        );

        $session->remove('json-import.file');
        $this->removeImportFile($filePath . $filename);

        return $this->render('tools/backup/import_finish.html.twig', [
            'results' => $importer->resultsAsString(),
        ]);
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

    #[Route(path: '', name: 'tools-backup-json', methods: ['GET'])]
    public function uploadFormAction(): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        return $this->render('tools/backup/upload_form.html.twig', [
            'runalyzeVersion' => $this->runalyzeVersion,
        ]);
    }
}

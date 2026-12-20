<?php

namespace Runalyze\Bundle\CoreBundle\Controller\My\Tools;

use Doctrine\DBAL\Connection;
use LogicException;
use Runalyze\Bundle\CoreBundle\Component\Tool\Backup\FilenameHandler;
use Runalyze\Bundle\CoreBundle\Component\Tool\Backup\JsonBackupAnalyzer;
use Runalyze\Bundle\CoreBundle\Component\Tool\Backup\JsonImporter;
use Runalyze\Bundle\CoreBundle\Component\Tool\UploadFilename;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Services\LegacyCache;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\Routing\Attribute\Route;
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
        private readonly RequestStack $requestStack,
        private readonly TranslatorInterface $translator,
        private readonly Connection $connection
    ) {}

    protected function getImportFilePath(): string
    {
        return $this->dataDirectory . '/backup-tool/import/';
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

    private function getStoredImportFilename(Session $session): ?string
    {
        $storedFilename = $session->getFlashBag()
            ->get('json-import.file')[0] ?? null;

        return is_string($storedFilename) ? UploadFilename::fromClientOriginalName($storedFilename) : null;
    }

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
        } catch (FileException $fileException) {
            return $this->json([
                'error' => 'Moving file did not work. Set chmod 777 for data/backup-tool/import/ ' . $fileException->getMessage(),
            ]);
        }

        $this->getFlashBagAwareSession()
            ->getFlashBag()
            ->set('json-import.file', $filename);

        return $this->json([
            'success' => true,
        ]);
    }

    #[Route(path: '/import', name: 'tools-backup-json-import', methods: ['GET', 'POST'])]
    public function backupImportAction(): RedirectResponse|Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        $session = $this->getFlashBagAwareSession();
        $sessionFlashBag = $session->getFlashBag();

        if (! $sessionFlashBag->has('json-import.file')) {
            return $this->redirectToRoute('tools-backup-json');
        }

        $filename = $this->getStoredImportFilename($session);

        if ($filename === null) {
            return $this->redirectToRoute('tools-backup-json');
        }

        $filePath = $this->getImportFilePath();
        $fileInfo = new \SplFileInfo($filePath . $filename);
        $analyzer = new JsonBackupAnalyzer($filePath . $filename, $this->runalyzeVersion);

        if (! $analyzer->fileIsOkay()) {
            return $this->renderBadBackup($filePath . $filename, $analyzer);
        }

        $sessionFlashBag->set('json-import.file', $filename);

        return $this->render('tools/backup/import_form.html.twig', [
            'file' => $fileInfo,
            'numActivities' => $analyzer->count('runalyze_training'),
            'numBodyValues' => $analyzer->count('runalyze_user'),
        ]);
    }

    #[Route(path: '/import/do', name: 'tools-backup-json-import-do', methods: ['GET', 'POST'])]
    public function backupImportDoAction(Request $request, LegacyCache $legacyCache, ?Account $account = null): RedirectResponse|Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        if (! $account instanceof Account) {
            throw $this->createAccessDeniedException();
        }

        $session = $this->getFlashBagAwareSession();

        if (! $session->getFlashBag()->has('json-import.file')) {
            return $this->redirectToRoute('tools-backup-json');
        }

        $filename = $this->getStoredImportFilename($session);

        if ($filename === null) {
            return $this->redirectToRoute('tools-backup-json');
        }

        $filePath = $this->getImportFilePath();
        $analyzer = new JsonBackupAnalyzer($filePath . $filename, $this->runalyzeVersion);

        if (! $analyzer->fileIsOkay()) {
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

        $importer->enableOverwritingConfig((bool) $request->request->get('overwrite_config'));
        $importer->enableOverwritingDataset((bool) $request->request->get('overwrite_dataset'));
        $importer->enableOverwritingPlugins((bool) $request->request->get('overwrite_plugin'));
        $importer->importData(
            deleteActivities: (bool) $request->request->get('delete_trainings'),
            deleteBodyValues: (bool) $request->request->get('delete_user_data'),
            synchronizeConfiguration: true
        );

        return $this->render('tools/backup/import_finish.html.twig', [
            'results' => $importer->resultsAsString(),
        ]);
    }

    private function renderBadBackup(string $filename, JsonBackupAnalyzer $analyzer): Response
    {
        new Filesystem()->remove($filename);

        return $this->render('tools/backup/import_bad_file.html.twig', [
            'file' => new \SplFileInfo($filename),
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

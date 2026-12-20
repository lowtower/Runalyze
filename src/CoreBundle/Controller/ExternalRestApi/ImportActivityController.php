<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Controller\ExternalRestApi;

use Exception;
use Psr\Log\LoggerInterface;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityImportStatus;
use Runalyze\Bundle\CoreBundle\Component\Tool\UploadFilename;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Exception\DuplicateUploadFileNameException;
use Runalyze\Bundle\CoreBundle\Exception\InvalidUploadFileNameException;
use Runalyze\Bundle\CoreBundle\Services\Import\ActivityBulkImporter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

class ImportActivityController extends AbstractController
{
    public const string GENERIC_ERROR_MSG = 'ERROR: The import failed. Details have been written to the server log.';

    public const string TEMP_FOLDER_ERROR_MSG = 'ERROR: Error while creating temp folder!';

    public function __construct(
        private readonly ActivityBulkImporter $importer,
        private readonly LoggerInterface $logger,
        private readonly Filesystem $filesystem
    ) {}

    /**
     * @throws AccessDeniedException
     */
    #[Route(path: '/api/import/activity', methods: ['POST'])]
    public function postImportActivity(Request $request, ?Account $account = null): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        if (! $account instanceof Account) {
            throw $this->createAccessDeniedException();
        }

        $files = $request->files->all();
        foreach ($files as $file) {
            if (! $file instanceof UploadedFile) {
                return $this->plainText('ERROR: Invalid uploaded file.', Response::HTTP_BAD_REQUEST);
            }
        }

        $username = $account->getUsername();
        $uploadDir = $this->createUploadDir($username);
        if ($uploadDir === null) {
            return $this->plainText(self::TEMP_FOLDER_ERROR_MSG, Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        try {
            $names = $this->getSafeFileNames($files);
            $paths = [];
            foreach ($files as $key => $file) {
                $paths[] = $file->move($uploadDir, $names[$key])->getPathname();
            }

            sort($paths);
            $statuses = $this->importer->import($account, $paths);
            $lines = [];
            $failed = 0;
            foreach ($paths as $path) {
                $status = $statuses[$path] ?? ActivityImportStatus::Failed;
                $lines[] = basename($path) . ' ... ' . $status->value;
                if ($status !== ActivityImportStatus::Imported) {
                    ++$failed;
                }
            }

            if ($failed > 0) {
                $lines[] = 'WARNING: ' . $failed . ' of ' . count($paths) . ' files are NOT imported successfully - please check the above protocol.';
            }

            return $this->plainText(implode(PHP_EOL, $lines), $failed > 0 ? Response::HTTP_ACCEPTED : Response::HTTP_OK);
        } catch (InvalidUploadFileNameException $exception) {
            return $this->plainText('ERROR: ' . $exception->getMessage(), Response::HTTP_BAD_REQUEST);
        } catch (DuplicateUploadFileNameException $exception) {
            return $this->plainText('ERROR: ' . $exception->getMessage(), Response::HTTP_INTERNAL_SERVER_ERROR);
        } catch (Exception $exception) {
            $this->logger->error('Activity import via REST API failed.', [
                'username' => $username,
                'exception' => $exception,
            ]);

            return $this->plainText(self::GENERIC_ERROR_MSG, Response::HTTP_INTERNAL_SERVER_ERROR);
        } finally {
            $this->removeUploadDir($uploadDir);
        }
    }

    private function plainText(string $message, int $status): Response
    {
        return new Response($message . PHP_EOL, $status, [
            'Content-Type' => 'text/plain',
        ]);
    }

    /**
     * @param UploadedFile[] $allfiles
     *
     * @return array<array-key, string>
     *
     * @throws InvalidUploadFileNameException if an uploaded file has an unusable client file name
     * @throws DuplicateUploadFileNameException if two uploaded files share the same client file name
     */
    private function getSafeFileNames(array $allfiles): array
    {
        $fileNames = [];
        $seenFileNames = [];

        foreach ($allfiles as $key => $file) {
            $fileName = UploadFilename::fromClientOriginalName($file->getClientOriginalName());

            if ($fileName === null) {
                throw new InvalidUploadFileNameException('One uploaded file has an invalid file name.');
            }

            if (isset($seenFileNames[$fileName])) {
                throw new DuplicateUploadFileNameException(sprintf(
                    'Multiple uploaded files share the file name "%s". Each uploaded file must have a unique name, otherwise one would silently overwrite the other before import.',
                    $fileName
                ));
            }

            $seenFileNames[$fileName] = true;
            $fileNames[$key] = $fileName;
        }

        return $fileNames;
    }

    private function createUploadDir(string $username): ?string
    {
        $tmpDir = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . rawurlencode($username) . '_' . bin2hex(random_bytes(16));

        try {
            $this->filesystem->mkdir($tmpDir, 0700);
        } catch (IOException $ioException) {
            $this->logger->error('Temporary upload directory could not be created.', [
                'directory' => $tmpDir,
                'exception' => $ioException,
            ]);

            return null;
        }

        return $tmpDir;
    }

    private function removeUploadDir(string $uploadDir): void
    {
        try {
            $this->filesystem->remove($uploadDir);
        } catch (IOException $ioException) {
            $this->logger->warning('Temporary upload directory could not be removed.', [
                'directory' => $uploadDir,
                'exception' => $ioException,
            ]);
        }
    }
}

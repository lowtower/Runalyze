<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Controller\ExternalRestApi;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Runalyze\Bundle\CoreBundle\Controller\ExternalRestApi\ImportActivityController;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Services\Import\ActivityBulkImporter;
use RuntimeException;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class ImportActivityControllerUnitTest extends TestCase
{
    private const string USERNAME = 'unit_test_user';

    private LoggerInterface&Stub $logger;

    private ImportActivityController $controller;

    /**
     * @var string[]
     */
    private array $temporaryFiles = [];

    protected function setUp(): void
    {
        $this->logger = $this->createStub(LoggerInterface::class);

        $this->controller = $this->createController();
    }

    protected function tearDown(): void
    {
        $filesystem = new Filesystem();

        $filesystem->remove($this->temporaryFiles);
        $filesystem->remove($this->findTemporaryUploadDirectories(self::USERNAME));
    }

    private function createController(
        ?LoggerInterface $logger = null,
        ?ActivityBulkImporter $importer = null
    ): ImportActivityController {
        return new ImportActivityController(
            $importer ?? $this->createStub(ActivityBulkImporter::class),
            $logger ?? $this->logger,
            new Filesystem()
        );
    }

    private function createAccount(string $username = self::USERNAME): Account
    {
        return new Account(1_700_000_000)->setUsername($username);
    }

    private function createUploadedFile(string $clientFileName, int $error = UPLOAD_ERR_OK): UploadedFile
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'import_unit_');
        $this->temporaryFiles[] = $path;

        return new UploadedFile($path, $clientFileName, 'application/octet-stream', $error, true);
    }

    /**
     * @param UploadedFile[] $files
     */
    private function postImport(array $files): Response
    {
        return $this->controller->postImportActivity(new Request(files: $files), $this->createAccount());
    }

    /**
     * @return string[]
     */
    private function findTemporaryUploadDirectories(string $username): array
    {
        return glob(sys_get_temp_dir() . '/' . $username . '_*') ?: [];
    }

    public function testDuplicateFileNamesAreReportedWithTheirNameAsPlainText(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->never())
            ->method('error');

        $controller = $this->createController(logger: $logger);

        $response = $controller->postImportActivity(
            new Request(files: [
                'file1' => $this->createUploadedFile('same-name.fit'),
                'file2' => $this->createUploadedFile('same-name.fit'),
            ]),
            $this->createAccount()
        );

        $this->assertSame(Response::HTTP_INTERNAL_SERVER_ERROR, $response->getStatusCode());
        $this->assertStringStartsWith('text/plain', (string) $response->headers->get('Content-Type'));
        $this->assertStringContainsString('Multiple uploaded files share the file name "same-name.fit"', (string) $response->getContent());
        $this->assertStringNotContainsString(ImportActivityController::GENERIC_ERROR_MSG, (string) $response->getContent());
    }

    public function testTemporaryUploadDirectoryIsRemovedAfterDuplicateFileNames(): void
    {
        $this->postImport([
            'file1' => $this->createUploadedFile('same-name.fit'),
            'file2' => $this->createUploadedFile('same-name.fit'),
        ]);

        $this->assertSame([], $this->findTemporaryUploadDirectories(self::USERNAME));
    }

    #[DataProvider('uploadErrors')]
    public function testFileThatCannotBeMovedProducesGenericErrorWithoutDetails(int $uploadError): void
    {
        $response = $this->postImport([
            'file1' => $this->createUploadedFile('private-name.fit', $uploadError),
        ]);

        $this->assertSame(Response::HTTP_INTERNAL_SERVER_ERROR, $response->getStatusCode());
        $this->assertStringContainsString(ImportActivityController::GENERIC_ERROR_MSG, (string) $response->getContent());
        $this->assertStringNotContainsString('private-name.fit', (string) $response->getContent());
    }

    #[DataProvider('uploadErrors')]
    public function testFileThatCannotBeMovedIsLoggedWithUsernameAndException(int $uploadError): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())
            ->method('error')
            ->with(
                'Activity import via REST API failed.',
                self::callback(static fn (array $context): bool => $context['username'] === self::USERNAME
                    && $context['exception'] instanceof FileException)
            );

        $controller = $this->createController(logger: $logger);

        $controller->postImportActivity(
            new Request(files: [
                'file1' => $this->createUploadedFile('private-name.fit', $uploadError),
            ]),
            $this->createAccount()
        );
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function uploadErrors(): iterable
    {
        yield 'file exceeds upload_max_filesize' => [UPLOAD_ERR_INI_SIZE];
        yield 'file was only partially uploaded' => [UPLOAD_ERR_PARTIAL];
        yield 'temporary folder is missing' => [UPLOAD_ERR_NO_TMP_DIR];
        yield 'file cannot be written to disk' => [UPLOAD_ERR_CANT_WRITE];
        yield 'a php extension stopped the upload' => [UPLOAD_ERR_EXTENSION];
    }

    public function testTemporaryUploadDirectoryIsRemovedAfterFileThatCannotBeMoved(): void
    {
        $this->postImport([
            'file1' => $this->createUploadedFile('private-name.fit', UPLOAD_ERR_CANT_WRITE),
        ]);

        $this->assertSame([], $this->findTemporaryUploadDirectories(self::USERNAME));
    }

    public function testBulkImportFailureLogsTheExceptionAndRemovesTheStagedUpload(): void
    {
        $failure = new RuntimeException('Private import details');
        $importer = $this->createMock(ActivityBulkImporter::class);
        $importer->expects($this->once())
            ->method('import')
            ->willThrowException($failure);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())
            ->method('error')
            ->with('Activity import via REST API failed.', [
                'username' => self::USERNAME,
                'exception' => $failure,
            ]);

        $controller = $this->createController(logger: $logger, importer: $importer);
        $response = $controller->postImportActivity(new Request(files: [
            'file' => $this->createUploadedFile('private.fit'),
        ]), $this->createAccount());

        $this->assertSame(Response::HTTP_INTERNAL_SERVER_ERROR, $response->getStatusCode());
        $this->assertSame(ImportActivityController::GENERIC_ERROR_MSG . PHP_EOL, $response->getContent());
        $this->assertSame([], $this->findTemporaryUploadDirectories(self::USERNAME));
    }

    public function testImportFailsWithTempFolderMessageWhenUploadDirectoryCannotBeCreated(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())
            ->method('error')
            ->with(
                'Temporary upload directory could not be created.',
                self::callback(static fn (array $context): bool => is_string($context['directory']) && isset($context['exception']))
            );

        $controller = $this->createController(logger: $logger);

        $response = $controller->postImportActivity(
            new Request(files: [
                'file1' => $this->createUploadedFile('any.fit'),
            ]),
            $this->createAccount(str_repeat('a', 300))
        );

        $this->assertSame(Response::HTTP_INTERNAL_SERVER_ERROR, $response->getStatusCode());
        $this->assertStringContainsString(ImportActivityController::TEMP_FOLDER_ERROR_MSG, (string) $response->getContent());
    }
}

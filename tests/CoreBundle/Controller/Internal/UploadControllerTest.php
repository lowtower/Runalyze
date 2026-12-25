<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Controller\Internal;

use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;

#[\PHPUnit\Framework\Attributes\Group('requiresKernel')]
#[\PHPUnit\Framework\Attributes\Group('requiresClient')]
final class UploadControllerTest extends AbstractFixturesAwareWebTestCase
{
    protected Account $Account;

    protected function setUp(): void
    {
        parent::setUp();

        $this->Account = $this->getDefaultAccount();
    }

    private function getPathToImportedFiles(): string
    {
        return self::getContainer()->getParameter('app.data_directory') . '/import/accounts/' . $this->Account->getId() . '/';
    }

    private function createTempFileWithContent(string $content): string
    {
        $path = tempnam(sys_get_temp_dir(), 'upload_test_');
        file_put_contents($path, $content);

        return $path;
    }

    private function upload(UploadedFile $file): void
    {
        $token = $this->Client->request('GET', '/activity/upload')
            ->filter('[data-runalyze-activity-upload]')
            ->attr('data-csrf-token');
        $this->Client->request('POST', '/_internal/upload', [
            '_token' => (string) $token,
        ], [
            'qqfile' => $file,
        ]);
    }

    /**
     * @param array<string, string> $parameters
     */
    #[\PHPUnit\Framework\Attributes\TestWith([[]])]
    #[\PHPUnit\Framework\Attributes\TestWith([[
        '_token' => 'invalid',
    ]])]
    public function testUploadActionRejectsMissingOrInvalidToken(array $parameters): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $sourcePath = $this->createTempFileWithContent('data');

        try {
            $this->Client->request('POST', '/_internal/upload', $parameters, [
                'qqfile' => new UploadedFile($sourcePath, 'forged.gpx', null, null, true),
            ]);

            $this->assertStatusCode(403, $this->Client);
            $this->assertFileExists($sourcePath);
            $this->assertFileDoesNotExist($this->getPathToImportedFiles() . 'forged.gpx');
        } finally {
            new Filesystem()->remove([$sourcePath, $this->getPathToImportedFiles() . 'forged.gpx']);
        }
    }

    public function testUploadActionRejectsNestedFiles(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $sourcePath = $this->createTempFileWithContent('data');

        try {
            $this->Client->request('POST', '/_internal/upload', [], [
                'qqfile' => [
                    new UploadedFile($sourcePath, 'nested.gpx', null, null, true),
                ],
            ]);

            $this->isSuccessful($this->Client->getResponse());
            $this->assertSame([
                'error' => 'No file given.',
            ], json_decode((string) $this->Client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR));
            $this->assertFileExists($sourcePath);
        } finally {
            new Filesystem()->remove($sourcePath);
        }
    }

    public function testUploadActionRequiresAuthentication(): void
    {
        $this->Client->request('POST', '/_internal/upload');

        $this->isSuccessful($this->Client->getResponse(), false);
    }

    public function testUploadActionReturnsErrorWhenNoFileGiven(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $this->Client->request('POST', '/_internal/upload');

        $this->isSuccessful($this->Client->getResponse());
        $this->assertSame(
            [
                'error' => 'No file given.',
            ],
            json_decode((string) $this->Client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)
        );
    }

    public function testPartialUploadDoesNotExposeFilesystemDetails(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $path = $this->createTempFileWithContent('partial');

        try {
            $this->upload(new UploadedFile($path, 'partial.fit', null, UPLOAD_ERR_PARTIAL, true));

            $this->assertStatusCode(200, $this->Client);
            $this->assertJsonStringEqualsJsonString('{"error":"Moving file did not work."}', (string) $this->Client->getResponse()->getContent());
            $this->assertFileExists($path);
        } finally {
            new Filesystem()->remove($path);
        }
    }

    public function testUploadActionMovesUploadedFileAndReturnsSuccess(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        $sourcePath = $this->createTempFileWithContent('fake activity data');
        $targetPath = $this->getPathToImportedFiles() . 'activity.gpx';
        $uploadedFile = new UploadedFile($sourcePath, 'activity.gpx', null, null, true);

        try {
            $this->upload($uploadedFile);

            $this->isSuccessful($this->Client->getResponse());
            $this->assertSame(
                [
                    'success' => true,
                ],
                json_decode((string) $this->Client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)
            );
            $this->assertFileExists($targetPath);
            $this->assertSame('fake activity data', file_get_contents($targetPath));
        } finally {
            new Filesystem()->remove($targetPath);
            if (file_exists($sourcePath)) {
                unlink($sourcePath);
            }
        }
    }

    public function testFailedPublicationRemovesThePrivateStagingFile(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $directory = $this->getPathToImportedFiles();
        $source = $this->createTempFileWithContent('data');

        try {
            $this->upload(new UploadedFile($source, str_repeat('a', 300) . '.fit', null, null, true));

            $this->assertJsonStringEqualsJsonString('{"error":"Moving file did not work."}', (string) $this->Client->getResponse()->getContent());
            $this->assertSame([], glob($directory . '.upload-*'));
        } finally {
            new Filesystem()->remove($source);
        }
    }

    public function testCollidingNormalizedNamesPreserveThePendingUpload(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $directory = $this->getPathToImportedFiles();
        $target = $directory . 'a_-_b.fit';
        $filesystem = new Filesystem();
        $filesystem->dumpFile($target, 'first');
        $source = $this->createTempFileWithContent('second');

        try {
            $this->upload(new UploadedFile($source, 'a;b.fit', null, null, true));

            $this->assertJsonStringEqualsJsonString('{"error":"An upload with this name is already pending."}', (string) $this->Client->getResponse()->getContent());
            $this->assertSame('first', file_get_contents($target));
            $this->assertSame([], glob($directory . '.upload-*'));
        } finally {
            $filesystem->remove([$target, $source]);
        }
    }

    public function testUploadActionReplacesSemicolonsInStoredFileName(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        $sourcePath = $this->createTempFileWithContent('data');
        $targetPath = $this->getPathToImportedFiles() . 'activity_-_with_-_semicolons.gpx';
        $uploadedFile = new UploadedFile($sourcePath, 'activity;with;semicolons.gpx', null, null, true);

        try {
            $this->upload($uploadedFile);

            $this->isSuccessful($this->Client->getResponse());
            $this->assertFileExists($targetPath);
        } finally {
            new Filesystem()->remove($targetPath);
            if (file_exists($sourcePath)) {
                unlink($sourcePath);
            }
        }
    }

    public function testUploadActionStoresFilesInsideImportDirectoryWhenClientFileNameContainsPath(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        $sourcePath = $this->createTempFileWithContent('data');
        $targetPath = $this->getPathToImportedFiles() . 'escaped-upload.gpx';
        $outsidePath = $this->getPathToImportedFiles() . '../escaped-upload.gpx';
        $uploadedFile = new UploadedFile($sourcePath, '../escaped-upload.gpx', null, null, true);

        try {
            $this->upload($uploadedFile);

            $this->isSuccessful($this->Client->getResponse());
            $this->assertFileExists($targetPath);
            $this->assertFileDoesNotExist($outsidePath);
        } finally {
            new Filesystem()->remove([$targetPath, $outsidePath]);
            if (file_exists($sourcePath)) {
                unlink($sourcePath);
            }
        }
    }

    public function testUploadActionReturnsErrorForFileNameThatIsNotValidUtf8(): void
    {
        if (! class_exists('Normalizer')) {
            $this->markTestSkipped('ext-intl (Normalizer) is not installed.');
        }

        $this->loginClient($this->Client, $this->Account, 'default');

        $sourcePath = $this->createTempFileWithContent('data');
        $uploadedFile = new UploadedFile($sourcePath, "\xB1\x31-invalid.gpx", null, null, true);

        try {
            $this->upload($uploadedFile);

            $this->isSuccessful($this->Client->getResponse());
            $this->assertSame(
                [
                    'error' => 'The given file name is not valid UTF-8 and could not be normalized.',
                ],
                json_decode((string) $this->Client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)
            );
        } finally {
            if (file_exists($sourcePath)) {
                unlink($sourcePath);
            }
        }
    }
}

<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Controller\My\Tools;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\Attributes\TestWith;
use Runalyze\Bundle\CoreBundle\Component\Tool\Backup\JsonBackupAnalyzer;
use Runalyze\Bundle\CoreBundle\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Process\Process;

#[\PHPUnit\Framework\Attributes\Group('requiresKernel')]
#[\PHPUnit\Framework\Attributes\Group('requiresClient')]
#[\PHPUnit\Framework\Attributes\Group('requiresDoctrine')]
final class JsonImportToolControllerTest extends AbstractFixturesAwareWebTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->getDefaultAccount();
    }

    protected function getImportFilePath(): string
    {
        return self::getContainer()->getParameter('app.data_directory') . '/backup-tool/import/';
    }

    protected function getRunalyzeVersion(): string
    {
        return (string) self::getContainer()->getParameter('RUNALYZE_VERSION');
    }

    /**
     * Uploads are stored under a server-generated, account-prefixed filename,
     * so the stored file can be found by matching that pattern.
     */
    protected function findGeneratedImportFile(string $importPath, int $accountId): ?string
    {
        $matches = glob($importPath . $accountId . '-import-*.json.gz');

        return ($matches !== false && $matches !== []) ? $matches[0] : null;
    }

    protected function removeGeneratedImportFiles(string $importPath, int $accountId): void
    {
        foreach (glob($importPath . $accountId . '-import-*.json.gz') ?: [] as $generatedFile) {
            new Filesystem()->remove($generatedFile);
        }
    }

    /**
     * @return string[]
     */
    protected function allExpectedBackupTables(): array
    {
        return [
            'runalyze_account',
            'runalyze_conf',
            'runalyze_dataset',
            'runalyze_hrv',
            'runalyze_plugin',
            'runalyze_plugin_conf',
            'runalyze_route',
            'runalyze_sport',
            'runalyze_swimdata',
            'runalyze_training',
            'runalyze_trackdata',
            'runalyze_type',
            'runalyze_user',
            'runalyze_equipment_type',
            'runalyze_equipment_sport',
            'runalyze_equipment_to_sport',
            'runalyze_equipment',
            'runalyze_activity_equipment',
            'runalyze_activity_tag',
            'runalyze_tag',
            'runalyze_raceresult',
        ];
    }

    /**
     * @param string[] $tableNames
     * @param array<string, list<string>> $rowsByTable JSON-encoded backup rows
     */
    protected function createBackupGzipFile(string $path, array $tableNames, string $version, array $rowsByTable = []): void
    {
        $resource = gzopen($path, 'wb9');
        $this->assertIsResource($resource);

        foreach ($tableNames as $tableName) {
            gzwrite($resource, '{"TABLE":"' . $tableName . '"}' . "\n");

            foreach ($rowsByTable[$tableName] ?? [] as $row) {
                gzwrite($resource, $row . "\n");
            }

            gzwrite($resource, "\n");
        }

        gzwrite($resource, 'version=' . $version . "\n");
        gzclose($resource);
    }

    protected function uploadBackupFile(KernelBrowser $client, string $localPath, string $originalFilename): void
    {
        $uploadedFile = new UploadedFile($localPath, $originalFilename, null, null, true);

        $this->uploadFile($client, $uploadedFile);
    }

    private function uploadFile(KernelBrowser $client, UploadedFile $file): void
    {
        $token = $client->request('GET', '/my/tools/backup-import')
            ->filter('[data-runalyze-backup-upload]')
            ->attr('data-csrf-token');
        $client->request('POST', '/my/tools/backup-import/upload', [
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
    public function testBackupUploadActionRejectsMissingOrInvalidToken(array $parameters): void
    {
        $filesystem = new Filesystem();
        $localPath = sys_get_temp_dir() . '/' . uniqid('backup-test-', true) . '.json.gz';
        $filesystem->dumpFile($localPath, 'backup content');

        try {
            $client = $this->makeAuthenticatedClient();
            $client->request('POST', '/my/tools/backup-import/upload', $parameters, [
                'qqfile' => new UploadedFile($localPath, 'forged.json.gz', null, null, true),
            ]);

            $this->assertStatusCode(403, $client);
            $this->assertFileExists($localPath);

            $client->request('GET', '/my/tools/backup-import/import');
            $this->assertStatusCode(302, $client);
        } finally {
            $filesystem->remove($localPath);
        }
    }

    public function testBackupUploadActionRejectsNestedFiles(): void
    {
        $filesystem = new Filesystem();
        $localPath = sys_get_temp_dir() . '/' . uniqid('backup-test-', true) . '.json.gz';
        $filesystem->dumpFile($localPath, 'backup content');

        try {
            $client = $this->makeAuthenticatedClient();
            $client->request('POST', '/my/tools/backup-import/upload', [], [
                'qqfile' => [
                    new UploadedFile($localPath, 'nested.json.gz', null, null, true),
                ],
            ]);

            $this->assertStatusCode(200, $client);
            $this->assertJsonStringEqualsJsonString('{"error":"File upload did not work."}', (string) $client->getResponse()->getContent());
            $this->assertFileExists($localPath);
        } finally {
            $filesystem->remove($localPath);
        }
    }

    public function testUploadFormActionRequiresAuthentication(): void
    {
        $client = $this->makeClient();
        $client->request('GET', '/my/tools/backup-import');

        $this->isSuccessful($client->getResponse(), false);
    }

    public function testUploadFormActionIsAccessibleForLoggedInUser(): void
    {
        $client = $this->makeAuthenticatedClient();
        $page = $client->request('GET', '/my/tools/backup-import');

        $this->assertStatusCode(200, $client);
        $upload = $page->filter('[data-runalyze-backup-upload]');
        $this->assertCount(1, $upload);
        $this->assertStringEndsWith('/my/tools/backup-import/upload', (string) $upload->attr('data-upload-endpoint'));
        $this->assertStringEndsWith('/my/tools/backup-import/import', (string) $upload->attr('data-import-url'));
        $this->assertCount(1, $upload->filter('#file-upload'));
        $this->assertStringContainsString('v' . $this->getRunalyzeVersion(), $page->filter('#backup-import')->text());
        $this->assertStringNotContainsString('new qq.FineUploaderBasic', (string) $client->getResponse()->getContent());

        $fragment = $client->xmlHttpRequest('GET', '/my/tools/backup-import');

        $this->assertStatusCode(200, $client);
        $this->assertCount(1, $fragment->filter('[data-runalyze-backup-upload]'));
    }

    public function testBackupUploadActionRequiresAuthentication(): void
    {
        $client = $this->makeClient();
        $client->request('POST', '/my/tools/backup-import/upload');

        $this->isSuccessful($client->getResponse(), false);
    }

    public function testBackupUploadActionReturnsErrorJsonWhenNoFileUploaded(): void
    {
        $client = $this->makeAuthenticatedClient();
        $client->request('POST', '/my/tools/backup-import/upload');

        $this->assertStatusCode(200, $client);
        $this->assertJsonStringEqualsJsonString(
            json_encode([
                'error' => 'File upload did not work.',
            ], JSON_THROW_ON_ERROR),
            (string) $client->getResponse()->getContent()
        );
    }

    public function testBackupUploadActionRejectsControlCharactersInFilename(): void
    {
        $filesystem = new Filesystem();
        $localPath = sys_get_temp_dir() . '/' . uniqid('backup-test-', true) . '.json.gz';
        $filesystem->dumpFile($localPath, 'backup content');

        try {
            $client = $this->makeAuthenticatedClient();
            $this->uploadBackupFile($client, $localPath, "invalid\x1F-name.json.gz");

            $this->assertStatusCode(200, $client);
            $this->assertJsonStringEqualsJsonString('{"error":"Invalid file name."}', (string) $client->getResponse()->getContent());
            $this->assertFileExists($localPath);

            $client->request('GET', '/my/tools/backup-import/import');

            $this->assertStatusCode(302, $client);
            $this->assertSame('/my/tools/backup-import', $client->getResponse()->headers->get('Location'));
        } finally {
            $filesystem->remove($localPath);
        }
    }

    public function testBackupUploadActionDoesNotQueuePartiallyUploadedFile(): void
    {
        $filesystem = new Filesystem();
        $localPath = sys_get_temp_dir() . '/' . uniqid('backup-test-', true) . '.json.gz';
        $filesystem->dumpFile($localPath, 'partial backup content');

        try {
            $client = $this->makeAuthenticatedClient();
            $this->uploadFile($client, new UploadedFile($localPath, 'partial-backup.json.gz', null, UPLOAD_ERR_PARTIAL, true));

            $this->assertStatusCode(200, $client);
            $response = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
            $this->assertArrayNotHasKey('success', $response);
            $this->assertSame('Moving file did not work.', $response['error']);
            $this->assertFileExists($localPath);

            $client->request('GET', '/my/tools/backup-import/import');

            $this->assertStatusCode(302, $client);
            $this->assertSame('/my/tools/backup-import', $client->getResponse()->headers->get('Location'));
        } finally {
            $filesystem->remove($localPath);
        }
    }

    public function testBackupUploadActionReturnsErrorJsonForWrongFileExtension(): void
    {
        $localPath = sys_get_temp_dir() . '/' . uniqid('backup-test-', true) . '.txt';
        file_put_contents($localPath, 'not a real backup');

        try {
            $client = $this->makeAuthenticatedClient();
            $this->uploadBackupFile($client, $localPath, 'not-a-backup.txt');

            $this->assertStatusCode(200, $client);
            $this->assertJsonStringEqualsJsonString(
                json_encode([
                    'error' => 'Wrong file extension.',
                ], JSON_THROW_ON_ERROR),
                (string) $client->getResponse()->getContent()
            );
        } finally {
            if (file_exists($localPath)) {
                unlink($localPath);
            }
        }
    }

    public function testBackupUploadActionMovesFileAndReturnsSuccessForValidExtension(): void
    {
        $importPath = $this->getImportFilePath();
        $filesystem = new Filesystem();
        $filesystem->mkdir($importPath);

        $accountId = $this->idOf($this->getDefaultAccount());

        $localPath = sys_get_temp_dir() . '/' . uniqid('backup-test-', true) . '.json.gz';
        file_put_contents($localPath, 'dummy content, only the extension is validated at upload time');

        $originalFilename = 'simple-upload-test.json.gz';

        try {
            $client = $this->makeAuthenticatedClient();
            $this->uploadBackupFile($client, $localPath, $originalFilename);

            $this->assertStatusCode(200, $client);
            $this->assertJsonStringEqualsJsonString(
                json_encode([
                    'success' => true,
                ], JSON_THROW_ON_ERROR),
                (string) $client->getResponse()->getContent()
            );

            $generatedFile = $this->findGeneratedImportFile($importPath, $accountId);
            $this->assertNotNull($generatedFile, 'Expected the upload to be stored under a server-generated, account-prefixed filename.');
            $this->assertMatchesRegularExpression(
                '/^\d+-import-\d{8}-\d{4}-[0-9a-f]{8}\.json\.gz$/',
                basename($generatedFile)
            );

            // the client-supplied filename must never be used as the storage name
            $this->assertFileDoesNotExist($importPath . $originalFilename);
        } finally {
            $filesystem->remove($importPath . $originalFilename);
            $this->removeGeneratedImportFiles($importPath, $accountId);
        }
    }

    /**
     * Regression test: the client-supplied original filename is fully
     * user-controlled. Before the fix it was used directly as the storage
     * path, so path components in the original filename could write the
     * upload outside the import directory.
     */
    public function testBackupUploadActionIgnoresPathComponentsInTheClientFilename(): void
    {
        $importPath = $this->getImportFilePath();
        $filesystem = new Filesystem();
        $filesystem->mkdir($importPath);

        $accountId = $this->idOf($this->getDefaultAccount());

        $localPath = sys_get_temp_dir() . '/' . uniqid('backup-test-', true) . '.json.gz';
        file_put_contents($localPath, 'dummy content, only the extension is validated at upload time');

        $maliciousFilename = '../../../client-escape-attempt.json.gz';

        try {
            $client = $this->makeAuthenticatedClient();
            $this->uploadBackupFile($client, $localPath, $maliciousFilename);

            $this->assertStatusCode(200, $client);
            $this->assertJsonStringEqualsJsonString(
                json_encode([
                    'success' => true,
                ], JSON_THROW_ON_ERROR),
                (string) $client->getResponse()->getContent()
            );

            // the upload must not escape the import directory
            $this->assertFileDoesNotExist($importPath . $maliciousFilename);

            // ... and must land under the server-generated, account-prefixed name
            $this->assertNotNull($this->findGeneratedImportFile($importPath, $accountId));
        } finally {
            $filesystem->remove($importPath . $maliciousFilename);
            $this->removeGeneratedImportFiles($importPath, $accountId);
        }
    }

    public function testBackupImportActionDoesNotReadOrRemoveFileOutsideImportDirectory(): void
    {
        $importPath = $this->getImportFilePath();
        $filesystem = new Filesystem();
        $filesystem->mkdir($importPath);

        $outsideFilename = 'outside-' . uniqid('', true) . '.json.gz';
        $outsidePath = dirname(rtrim($importPath, '/')) . '/' . $outsideFilename;
        $matchingVersion = JsonBackupAnalyzer::extractMajorAndMinorVersion($this->getRunalyzeVersion());
        $matchingVersion = $matchingVersion !== '' ? $matchingVersion : '1.0';

        $this->createBackupGzipFile($outsidePath, [], $matchingVersion);

        $localPath = sys_get_temp_dir() . '/' . uniqid('backup-test-', true) . '.json.gz';
        $this->createBackupGzipFile($localPath, [], $matchingVersion);

        try {
            $client = $this->makeAuthenticatedClient();
            $this->uploadBackupFile($client, $localPath, '../' . $outsideFilename);

            $client->request('GET', '/my/tools/backup-import/import');

            $this->assertStatusCode(200, $client);
            $this->assertFileExists($outsidePath);
            $this->assertFileDoesNotExist($importPath . $outsideFilename);
        } finally {
            $filesystem->remove([$localPath, $outsidePath, $importPath . $outsideFilename]);
        }
    }

    public function testBackupImportActionRequiresAuthentication(): void
    {
        $client = $this->makeClient();
        $client->request('GET', '/my/tools/backup-import/import');

        $this->isSuccessful($client->getResponse(), false);
    }

    public function testBackupImportActionRedirectsToUploadFormWhenNoFileWasUploadedBefore(): void
    {
        $client = $this->makeAuthenticatedClient();
        $client->request('GET', '/my/tools/backup-import/import');

        $this->assertStatusCode(302, $client);
        $this->assertSame(
            '/my/tools/backup-import',
            $client->getResponse()
                ->headers->get('Location')
        );
    }

    public function testBackupImportActionRemovesFileWhenVersionMismatches(): void
    {
        $importPath = $this->getImportFilePath();
        $filesystem = new Filesystem();
        $filesystem->mkdir($importPath);

        $accountId = $this->idOf($this->getDefaultAccount());

        $matchingVersion = JsonBackupAnalyzer::extractMajorAndMinorVersion($this->getRunalyzeVersion());
        [$major, $minor] = array_map(intval(...), explode('.', $matchingVersion !== '' ? $matchingVersion : '1.0'));
        $wrongVersion = ($major + 1) . '.' . $minor;

        $localPath = sys_get_temp_dir() . '/' . uniqid('backup-test-', true) . '.json.gz';
        $this->createBackupGzipFile($localPath, $this->allExpectedBackupTables(), $wrongVersion);

        $originalFilename = 'version-mismatch.json.gz';

        try {
            $client = $this->makeAuthenticatedClient();
            $this->uploadBackupFile($client, $localPath, $originalFilename);

            $client->request('GET', '/my/tools/backup-import/import');

            $this->assertStatusCode(200, $client);
            $this->assertNull($this->findGeneratedImportFile($importPath, $accountId), 'Expected the uploaded file to be removed.');
        } finally {
            $filesystem->remove($importPath . $originalFilename);
            $this->removeGeneratedImportFiles($importPath, $accountId);
        }
    }

    public function testBackupImportActionEscapesTheVersionFromTheUploadedFile(): void
    {
        $importPath = $this->getImportFilePath();
        $filesystem = new Filesystem();
        $filesystem->mkdir($importPath);
        $accountId = $this->idOf($this->getDefaultAccount());
        $version = '0.0<img class="injected">';
        $localPath = sys_get_temp_dir() . '/' . uniqid('backup-test-', true) . '.json.gz';
        $this->createBackupGzipFile($localPath, $this->allExpectedBackupTables(), $version);

        try {
            $client = $this->makeAuthenticatedClient();
            $this->uploadBackupFile($client, $localPath, 'version-markup.json.gz');

            $crawler = $client->request('GET', '/my/tools/backup-import/import');

            $this->assertStatusCode(200, $client);
            $this->assertCount(0, $crawler->filter('img.injected'));
            $this->assertStringContainsString($version, $crawler->filter('p.error')->text());
        } finally {
            $this->removeGeneratedImportFiles($importPath, $accountId);
        }
    }

    /**
     * Regression test for the fixed sort()-comparison bug: before the fix,
     * expectedTablesAreThere() always evaluated to true (comparing the
     * boolean return values of sort() instead of the sorted arrays), so a
     * backup file missing a table would incorrectly have been accepted.
     */
    public function testBackupImportActionRemovesFileWhenAnExpectedTableIsMissing(): void
    {
        $importPath = $this->getImportFilePath();
        $filesystem = new Filesystem();
        $filesystem->mkdir($importPath);

        $accountId = $this->idOf($this->getDefaultAccount());

        $tables = $this->allExpectedBackupTables();
        array_pop($tables);

        $matchingVersion = JsonBackupAnalyzer::extractMajorAndMinorVersion($this->getRunalyzeVersion());

        $localPath = sys_get_temp_dir() . '/' . uniqid('backup-test-', true) . '.json.gz';
        $this->createBackupGzipFile($localPath, $tables, $matchingVersion !== '' ? $matchingVersion : '1.0');

        $originalFilename = 'missing-table.json.gz';

        try {
            $client = $this->makeAuthenticatedClient();
            $this->uploadBackupFile($client, $localPath, $originalFilename);

            $client->request('GET', '/my/tools/backup-import/import');

            $this->assertStatusCode(200, $client);
            $this->assertNull($this->findGeneratedImportFile($importPath, $accountId), 'Expected the uploaded file to be removed.');
        } finally {
            $filesystem->remove($importPath . $originalFilename);
            $this->removeGeneratedImportFiles($importPath, $accountId);
        }
    }

    public function testBackupImportActionKeepsFileForValidBackup(): void
    {
        $importPath = $this->getImportFilePath();
        $filesystem = new Filesystem();
        $filesystem->mkdir($importPath);

        $accountId = $this->idOf($this->getDefaultAccount());

        $matchingVersion = JsonBackupAnalyzer::extractMajorAndMinorVersion($this->getRunalyzeVersion());

        $localPath = sys_get_temp_dir() . '/' . uniqid('backup-test-', true) . '.json.gz';
        $this->createBackupGzipFile($localPath, $this->allExpectedBackupTables(), $matchingVersion !== '' ? $matchingVersion : '1.0');

        $originalFilename = 'valid-empty-backup.json.gz';

        try {
            $client = $this->makeAuthenticatedClient();
            $this->uploadBackupFile($client, $localPath, $originalFilename);

            $client->request('GET', '/my/tools/backup-import/import');

            $this->assertStatusCode(200, $client);
            $this->assertNotNull($this->findGeneratedImportFile($importPath, $accountId), 'Expected the uploaded file to be kept.');
        } finally {
            $filesystem->remove($importPath . $originalFilename);
            $this->removeGeneratedImportFiles($importPath, $accountId);
        }
    }

    private function previewImport(KernelBrowser $client): string
    {
        $preview = $client->request('GET', '/my/tools/backup-import/import');
        $this->assertStatusCode(200, $client);
        $token = $preview->filter('input[name="_token"]')->attr('value');
        $this->assertIsString($token);
        $this->assertNotSame('', $token);

        return $token;
    }

    public function testImportRequiresPostAndTheTokenForTheCurrentBackup(): void
    {
        $importPath = $this->getImportFilePath();
        $accountId = $this->idOf($this->getDefaultAccount());
        $version = JsonBackupAnalyzer::extractMajorAndMinorVersion($this->getRunalyzeVersion());
        $path = sys_get_temp_dir() . '/' . uniqid('backup-confirmation-', true) . '.json.gz';
        $client = $this->makeAuthenticatedClient();

        try {
            $this->createBackupGzipFile($path, $this->allExpectedBackupTables(), $version);
            $this->uploadBackupFile($client, $path, 'first.json.gz');
            $client->request('POST', '/my/tools/backup-import/import/do', [
                'delete_trainings' => 'on',
            ]);
            $this->assertStatusCode(403, $client);
            $previousToken = $this->previewImport($client);
            $previousFile = $this->findGeneratedImportFile($importPath, $accountId);
            $this->assertNotNull($previousFile);

            $this->createBackupGzipFile($path, $this->allExpectedBackupTables(), $version);
            $this->uploadBackupFile($client, $path, 'second.json.gz');
            $this->assertFileDoesNotExist($previousFile);
            $token = $this->previewImport($client);
            $file = $this->findGeneratedImportFile($importPath, $accountId);
            $this->assertNotNull($file);

            $client->request('GET', '/my/tools/backup-import/import/do');
            $this->assertStatusCode(405, $client);
            $client->request('POST', '/my/tools/backup-import/import/do', [
                '_token' => $previousToken,
            ]);
            $this->assertStatusCode(403, $client);
            $client->request('POST', '/my/tools/backup-import/import/do?_token=' . urlencode($token));
            $this->assertStatusCode(403, $client);

            foreach (['invalid', ['on']] as $invalid) {
                $client->request('POST', '/my/tools/backup-import/import/do', [
                    '_token' => $token,
                    'delete_user_data' => $invalid,
                ]);
                $this->assertStatusCode(400, $client);
            }

            $this->assertFileExists($file);
            $this->previewImport($client);
        } finally {
            new Filesystem()->remove($path);
            $this->removeGeneratedImportFiles($importPath, $accountId);
        }
    }

    public function testBackupImportDoActionRevalidatesTheFileAfterPreview(): void
    {
        $importPath = $this->getImportFilePath();
        $filesystem = new Filesystem();
        $filesystem->mkdir($importPath);

        $accountId = $this->idOf($this->getDefaultAccount());
        $matchingVersion = JsonBackupAnalyzer::extractMajorAndMinorVersion($this->getRunalyzeVersion());
        $localPath = sys_get_temp_dir() . '/' . uniqid('backup-test-', true) . '.json.gz';
        $this->createBackupGzipFile($localPath, $this->allExpectedBackupTables(), $matchingVersion !== '' ? $matchingVersion : '1.0');

        try {
            $compressed = file_get_contents($localPath);
            $this->assertIsString($compressed);
            $contents = gzdecode($compressed);
            $this->assertIsString($contents);
            $malformed = gzencode(str_replace('{"TABLE":"runalyze_sport"}' . "\n", '{"TABLE":"runalyze_sport"}' . "\n" . '{"1":{"name":"Truncated"' . "\n", $contents));
            $this->assertIsString($malformed);
            $client = $this->makeAuthenticatedClient();
            $this->uploadBackupFile($client, $localPath, 'malformed-backup.json.gz');
            $token = $this->previewImport($client);
            $stagedFile = $this->findGeneratedImportFile($importPath, $accountId);
            $this->assertNotNull($stagedFile);
            $filesystem->dumpFile($stagedFile, $malformed);

            $client->request('POST', '/my/tools/backup-import/import/do', [
                '_token' => $token,
                'delete_trainings' => '1',
                'delete_user_data' => '1',
            ]);

            $this->assertStatusCode(200, $client);
            $this->assertStringContainsString('There is a problem with your file.', (string) $client->getResponse()->getContent());
            $this->assertNull($this->findGeneratedImportFile($importPath, $accountId));
        } finally {
            $filesystem->remove($localPath);
            $this->removeGeneratedImportFiles($importPath, $accountId);
        }
    }

    #[TestWith(['runalyze_type', '{"1":{"name":"Type without sport","sportid":null}}'])]
    #[TestWith(['runalyze_user', '{"1":{"time":"no timestamp","weight":"70"}}'])]
    public function testBackupImportDoActionExplainsThatDamagedRowsCannotBeImported(string $table, string $row): void
    {
        $importPath = $this->getImportFilePath();
        $filesystem = new Filesystem();
        $filesystem->mkdir($importPath);

        $accountId = $this->idOf($this->getDefaultAccount());
        $matchingVersion = JsonBackupAnalyzer::extractMajorAndMinorVersion($this->getRunalyzeVersion());
        $localPath = sys_get_temp_dir() . '/' . uniqid('backup-test-', true) . '.json.gz';
        $this->createBackupGzipFile($localPath, $this->allExpectedBackupTables(), $matchingVersion !== '' ? $matchingVersion : '1.0', [
            $table => [$row],
        ]);

        try {
            $client = $this->makeAuthenticatedClient();
            $this->uploadBackupFile($client, $localPath, 'damaged-row.json.gz');
            $client->request('POST', '/my/tools/backup-import/import/do', [
                '_token' => $this->previewImport($client),
                'delete_trainings' => '1',
            ]);

            $this->assertStatusCode(200, $client);
            $this->assertStringContainsString('Nothing has been imported or deleted.', (string) $client->getResponse()->getContent());
            $this->assertNull($this->findGeneratedImportFile($importPath, $accountId));
        } finally {
            $filesystem->remove($localPath);
            $this->removeGeneratedImportFiles($importPath, $accountId);
        }
    }

    #[\PHPUnit\Framework\Attributes\Group('dependsOnOldDatabase')]
    public function testBackupImportDoActionKeepsTheFileIfTheDatabaseIsLocked(): void
    {
        $importPath = $this->getImportFilePath();
        $filesystem = new Filesystem();
        $filesystem->mkdir($importPath);

        $accountId = $this->idOf($this->getDefaultAccount());
        $matchingVersion = JsonBackupAnalyzer::extractMajorAndMinorVersion($this->getRunalyzeVersion());
        $localPath = sys_get_temp_dir() . '/' . uniqid('backup-test-', true) . '.json.gz';
        $this->createBackupGzipFile($localPath, $this->allExpectedBackupTables(), $matchingVersion !== '' ? $matchingVersion : '1.0');

        $client = $this->makeAuthenticatedClient();
        $client->disableReboot();
        $connection = self::getContainer()->get('doctrine.dbal.unittest_connection');
        $this->assertInstanceOf(Connection::class, $connection);
        $lockingConnection = DriverManager::getConnection($connection->getParams());

        try {
            $this->uploadBackupFile($client, $localPath, 'locked-database.json.gz');
            $token = $this->previewImport($client);
            $connection->executeStatement('SET SESSION lock_wait_timeout = 1');
            $lockingConnection->executeStatement('LOCK TABLES runalyze_conf READ');

            $client->request('POST', '/my/tools/backup-import/import/do', [
                '_token' => $token,
            ]);

            $this->assertStatusCode(500, $client);
            $this->assertNotNull($this->findGeneratedImportFile($importPath, $accountId));
        } finally {
            $lockingConnection->close();
            $filesystem->remove($localPath);
            $this->removeGeneratedImportFiles($importPath, $accountId);
        }
    }

    public function testBackupImportDoActionRequiresAuthentication(): void
    {
        $client = $this->makeClient();
        $client->request('POST', '/my/tools/backup-import/import/do');

        $this->isSuccessful($client->getResponse(), false);
    }

    public function testBackupImportDoActionRedirectsToUploadFormWhenNoFileWasUploadedBefore(): void
    {
        $client = $this->makeAuthenticatedClient();
        $client->request('POST', '/my/tools/backup-import/import/do');

        $this->assertStatusCode(302, $client);
        $this->assertSame(
            '/my/tools/backup-import',
            $client->getResponse()
                ->headers->get('Location')
        );
    }

    #[\PHPUnit\Framework\Attributes\Group('dependsOnOldDatabase')]
    public function testPopulatedBackupImportDoesNotInitializeLegacyFrontend(): void
    {
        $filesystem = new Filesystem();
        $importPath = $this->getImportFilePath();
        $filesystem->mkdir($importPath);

        $accountId = $this->idOf($this->getDefaultAccount());
        $otherAccountId = $this->idOf($this->getEmptyAccount());
        $matchingVersion = JsonBackupAnalyzer::extractMajorAndMinorVersion($this->getRunalyzeVersion());
        $localPath = sys_get_temp_dir() . '/' . uniqid('backup-cold-', true) . '.json.gz';
        $sportName = uniqid('Backup sport ', true);

        $this->createBackupGzipFile($localPath, $this->allExpectedBackupTables(), $matchingVersion, [
            'runalyze_conf' => [
                '{"1":{"key":"MAINSPORT","value":"987654"}}',
                '{"2":{"key":"RUNNINGSPORT","value":"987654"}}',
                '{"3":{"key":"DISTANCE_UNIT_SYSTEM","value":"imperial"}}',
            ],
            'runalyze_sport' => [
                json_encode([
                    '987654' => [
                        'name' => $sportName,
                    ],
                ], JSON_THROW_ON_ERROR),
            ],
        ]);

        $script = <<<'PHP_WRAP'
        use App\Kernel;
        use PHPUnit\Framework\Assert;
        use Runalyze\Bundle\CoreBundle\Entity\Account;
        use Runalyze\Bundle\CoreBundle\Services\LegacyCache;
        use Symfony\Component\Dotenv\Dotenv;
        use Symfony\Component\HttpFoundation\File\UploadedFile;

        require 'vendor/autoload.php';
        new Dotenv()->bootEnv('.env');

        $assertCold = static function (): void {
            Assert::assertFalse(defined('RUNALYZE'));
            Assert::assertFalse(defined('FRONTEND_PATH'));
            Assert::assertFalse(defined('PREFIX'));
        };

        $assertCold();
        $kernel = new Kernel('test', true);
        $kernel->boot();

        try {
            $container = $kernel->getContainer()->get('test.service_container');
            $account = $container->get('doctrine')->getRepository(Account::class)->find((int) $argv[1]);
            Assert::assertInstanceOf(Account::class, $account);
            $accountId = (int) $account->getId();
            $otherAccountId = (int) $argv[2];
            $connection = $container->get('doctrine')->getConnection('unittest');
            $cache = $container->get(LegacyCache::class);
            $keyword = uniqid('backup-cold-', true);
            $cache->set($keyword, 'current', 3600, $accountId);
            $cache->set($keyword, 'other', 3600, $otherAccountId);
            $cache->set($keyword, 'shared', 3600);

            try {
                $connection->beginTransaction();

                try {
                    foreach ([$accountId, $otherAccountId] as $ownerId) {
                        if ($connection->fetchOne('SELECT id FROM runalyze_account WHERE id = ?', [$ownerId]) === false) {
                            $username = uniqid('backup-', true);
                            $connection->insert('runalyze_account', [
                                'id' => $ownerId,
                                'username' => $username,
                                'mail' => $username . '@example.test',
                            ]);
                        }
                    }

                    $connection->executeStatement('DELETE FROM runalyze_conf WHERE accountid IN (?, ?) AND `key` IN ("MAINSPORT", "RUNNINGSPORT", "DISTANCE_UNIT_SYSTEM")', [$accountId, $otherAccountId]);
                    $connection->executeStatement('INSERT INTO runalyze_conf (`accountid`, `category`, `key`, `value`) VALUES (?, ?, ?, ?)', [$otherAccountId, 'general', 'MAINSPORT', '987654']);

                    $client = $container->get('test.client');
                    $client->disableReboot();
                    $client->catchExceptions(false);
                    $client->loginUser($account, 'default');
                    $assertCold();

                    $uploadForm = $client->request('GET', '/my/tools/backup-import');
                    $client->request('POST', '/my/tools/backup-import/upload', [
                        '_token' => $uploadForm->filter('[data-runalyze-backup-upload]')->attr('data-csrf-token'),
                    ], [
                        'qqfile' => new UploadedFile($argv[3], 'cold-backup.json.gz', null, null, true),
                    ]);
                    Assert::assertSame(200, $client->getResponse()->getStatusCode());
                    Assert::assertJsonStringEqualsJsonString('{"success":true}', (string) $client->getResponse()->getContent());
                    $assertCold();

                    $preview = $client->request('GET', '/my/tools/backup-import/import');
                    Assert::assertSame(200, $client->getResponse()->getStatusCode());
                    $assertCold();

                    $client->request('POST', '/my/tools/backup-import/import/do', [
                        '_token' => $preview->filter('input[name="_token"]')->attr('value'),
                        'overwrite_config' => 'on',
                    ]);
                    Assert::assertSame(200, $client->getResponse()->getStatusCode());
                    Assert::assertStringContainsString('Your data has been imported.', (string) $client->getResponse()->getContent());
                    Assert::assertStringContainsString('data-runalyze-command="reload-content"', (string) $client->getResponse()->getContent());

                    $sportId = $connection->fetchOne('SELECT id FROM runalyze_sport WHERE accountid = ? AND name = ?', [$accountId, $argv[4]]);
                    Assert::assertNotFalse($sportId);
                    Assert::assertNotSame('987654', (string) $sportId);
                    $select = 'SELECT value FROM runalyze_conf WHERE accountid = ? AND `key` = ?';
                    Assert::assertSame((string) $sportId, $connection->fetchOne($select, [$accountId, 'MAINSPORT']));
                    Assert::assertSame((string) $sportId, $connection->fetchOne($select, [$accountId, 'RUNNINGSPORT']));
                    Assert::assertSame('imperial', $connection->fetchOne($select, [$accountId, 'DISTANCE_UNIT_SYSTEM']));
                    Assert::assertSame('987654', $connection->fetchOne($select, [$otherAccountId, 'MAINSPORT']));
                    Assert::assertFalse($connection->fetchOne($select, [$otherAccountId, 'RUNNINGSPORT']));
                    Assert::assertNull($cache->get($keyword, $accountId));
                    Assert::assertSame('other', $cache->get($keyword, $otherAccountId));
                    Assert::assertSame('shared', $cache->get($keyword));
                    $assertCold();
                } finally {
                    $connection->rollBack();
                }
            } finally {
                $cache->delete($keyword, $accountId);
                $cache->delete($keyword, $otherAccountId);
                $cache->delete($keyword);
            }
        } finally {
            $kernel->shutdown();
        }

        echo 'Backup import without legacy bootstrap passed.';
        PHP_WRAP;

        try {
            $process = new Process([
                PHP_BINARY,
                '-d',
                'display_errors=stderr',
                '-r',
                $script,
                (string) $accountId,
                (string) $otherAccountId,
                $localPath,
                $sportName,
            ], dirname(__DIR__, 5), [
                'APP_ENV' => 'test',
                'APP_DEBUG' => '1',
                'TEST_SQLITE_PATH' => (string) $this->getEntityManager()->getConnection()->getParams()['path'],
                'XDEBUG_MODE' => 'off',
            ]);
            $process->mustRun();
            $this->assertSame('Backup import without legacy bootstrap passed.', $process->getOutput());
        } finally {
            $filesystem->remove($localPath);
            $this->removeGeneratedImportFiles($importPath, $accountId);
        }
    }

    #[\PHPUnit\Framework\Attributes\Group('dependsOnOldDatabase')]
    public function testBackupImportDoActionImportsEmptyBackup(): void
    {
        $importPath = $this->getImportFilePath();
        $filesystem = new Filesystem();
        $filesystem->mkdir($importPath);

        $accountId = $this->idOf($this->getDefaultAccount());

        $matchingVersion = JsonBackupAnalyzer::extractMajorAndMinorVersion($this->getRunalyzeVersion());

        $localPath = sys_get_temp_dir() . '/' . uniqid('backup-test-', true) . '.json.gz';
        $this->createBackupGzipFile($localPath, $this->allExpectedBackupTables(), $matchingVersion !== '' ? $matchingVersion : '1.0');

        $originalFilename = 'full-round-trip.json.gz';

        try {
            $client = $this->makeAuthenticatedClient();
            $this->uploadBackupFile($client, $localPath, $originalFilename);

            $token = $this->previewImport($client);
            $client->request('POST', '/my/tools/backup-import/import/do', [
                '_token' => $token,
                'delete_trainings' => 'false',
                'delete_user_data' => 'off',
            ]);

            $this->assertStatusCode(200, $client);
            $content = (string) $client->getResponse()->getContent();
            $this->assertNull($this->findGeneratedImportFile($importPath, $accountId));
            $this->assertStringContainsString('Nothing changed.', $content);
            $this->assertStringContainsString('data-runalyze-command="reload-content"', $content);
            $this->assertStringNotContainsString('Runalyze.reloadContent();', $content);
        } finally {
            $filesystem->remove($importPath . $originalFilename);
            $this->removeGeneratedImportFiles($importPath, $accountId);
        }
    }
}

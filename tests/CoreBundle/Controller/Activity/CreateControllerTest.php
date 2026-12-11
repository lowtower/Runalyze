<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Controller\Activity;

use PHPUnit\Framework\Attributes\DataProvider;
use Runalyze\Bundle\CoreBundle\Component\Account\Registration;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Conf;
use Runalyze\Bundle\CoreBundle\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

#[\PHPUnit\Framework\Attributes\Group('requiresKernel')]
#[\PHPUnit\Framework\Attributes\Group('requiresClient')]
#[\PHPUnit\Framework\Attributes\Group('requiresDoctrine')]
#[\PHPUnit\Framework\Attributes\Group('import')]
final class CreateControllerTest extends AbstractFixturesAwareWebTestCase
{
    private const string FIXTURE_FIT_FILE = 'fit/FR265-with-self-evaluation.fit';

    protected Account $Account;

    /**
     * @var string[]
     */
    private array $temporaryImportCopies = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->Account = $this->registerUniqueAccount();
    }

    protected function tearDown(): void
    {
        $filesystem = new Filesystem();

        foreach ($this->temporaryImportCopies as $path) {
            if ($filesystem->exists($path)) {
                $filesystem->remove($path);
            }
        }

        parent::tearDown();
    }

    private function registerUniqueAccount(): Account
    {
        $account = new Account()
            ->setUsername('create_test_' . uniqid('', true))
            ->setMail('create_test_' . uniqid('', true) . '@example.test');

        /** @var UserPasswordHasherInterface $passwordEncoder */
        $passwordEncoder = self::getContainer()->get('security.user_password_hasher');

        $registration = new Registration($this->getEntityManager(), $passwordEncoder, new \Runalyze\Tests\Fake\FakeTranslator());
        $registration->setAccount($account);

        $account->setPassword($passwordEncoder->hashPassword($account, 'irrelevant-for-this-test'));
        $registeredAccount = $registration->registerAccount();

        return $this->getEntityManager()
            ->getRepository(Account::class)->find($registeredAccount->getId());
    }

    private function setTrainingCreateMode(string $mode): void
    {
        $this->getEntityManager()
            ->getRepository(Conf::class)
            ->updateOrInsert($this->Account, 'activity-form', 'TRAINING_CREATE_MODE', $mode);
    }

    private function importDirectory(): string
    {
        return self::getContainer()->getParameter('app.data_directory') . '/import/';
    }

    private function copyFixtureIntoImportDirectory(string $clientFileName, string $fixture = self::FIXTURE_FIT_FILE): string
    {
        $fixtureFitFile = TESTS_ROOT . '/testfiles/' . $fixture;
        $targetPath = $this->importDirectory() . $clientFileName;

        new Filesystem()->copy($fixtureFitFile, $targetPath, true);

        $this->temporaryImportCopies[] = $targetPath;

        return $clientFileName;
    }

    private function createUnsupportedDummyFileInImportDirectory(string $clientFileName): string
    {
        $targetPath = $this->importDirectory() . $clientFileName;

        file_put_contents($targetPath, 'this file has an extension no parser is registered for');

        $this->temporaryImportCopies[] = $targetPath;

        return $clientFileName;
    }

    private function responseContent(): string
    {
        return (string) $this->Client->getResponse()
            ->getContent();
    }

    public function testCreateActionRequiresAuthentication(): void
    {
        $this->Client->request('GET', '/activity/add');

        $this->isSuccessful($this->Client->getResponse(), false);
    }

    public function testCreateActionRendersUploadFormByDefault(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->Client->request('GET', '/activity/add');

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('id="upload-container"', $this->responseContent());
        $this->assertStringContainsString('data-runalyze-activity-upload', $this->responseContent());
        $this->assertStringNotContainsString('new qq.FineUploaderBasic', $this->responseContent());
    }

    public function testCreateActionFallsBackToUploadFormWhenModeIsGarmin(): void
    {
        $this->setTrainingCreateMode('garmin');
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->Client->request('GET', '/activity/add');

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('id="upload-container"', $this->responseContent());
        $this->assertStringContainsString('data-runalyze-activity-upload', $this->responseContent());
        $this->assertStringNotContainsString('new qq.FineUploaderBasic', $this->responseContent());
    }

    public function testCreateActionForwardsToNewActionWhenModeIsForm(): void
    {
        $this->setTrainingCreateMode('form');
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->Client->request('GET', '/activity/add');

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('id="activity"', $this->responseContent());
        $this->assertStringContainsString('data-activity-form="true"', $this->responseContent());
        $this->assertStringNotContainsString('Runalyze.initializeActivityForm()', $this->responseContent());
    }

    public function testUploadActionWithoutFileOrFilesParameterShowsTheUploadForm(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->Client->request('GET', '/activity/upload');

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('id="upload-container"', $this->responseContent());
        $this->assertStringContainsString('data-upload-endpoint=', $this->responseContent());
        $this->assertStringContainsString('data-import-url=', $this->responseContent());
        $this->assertStringContainsString('data-upload-unsupported', $this->responseContent());
        $this->assertStringContainsString('*.fit', $this->responseContent());
        $this->assertStringContainsString('*.gpx', $this->responseContent());
        $this->assertStringContainsString('*.zip', $this->responseContent());
    }

    private function requestImportWithoutRegisteredTranslator(string $url, bool $ajax = false): void
    {
        $previousTranslator = TranslatorRegistry::has() ? TranslatorRegistry::translator() : null;
        TranslatorRegistry::reset();

        try {
            if ($ajax) {
                $this->Client->xmlHttpRequest('GET', $url);
            } else {
                $this->Client->request('GET', $url);
            }

            $this->assertFalse(TranslatorRegistry::has());
        } finally {
            if ($previousTranslator instanceof TranslatorInterface) {
                TranslatorRegistry::set($previousTranslator);
            } else {
                TranslatorRegistry::reset();
            }
        }
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function provideImportRequestModes(): iterable
    {
        yield 'full page' => [false];
        yield 'AJAX fragment' => [true];
    }

    #[DataProvider('provideImportRequestModes')]
    public function testUploadActionImportsASingleValidFitFileAndRendersTheActivityForm(bool $ajax): void
    {
        $fileName = $this->copyFixtureIntoImportDirectory('create_test_' . uniqid('', true) . '.fit');
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->requestImportWithoutRegisteredTranslator('/activity/upload?file=' . $fileName, $ajax);

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('id="activity"', $this->responseContent());
        $this->assertStringContainsString('>Form</a>', $this->responseContent());
        $this->assertStringContainsString('data-activity-form-is-new="true"', $this->responseContent());
        $this->assertStringContainsString('id="fieldset-sports"', $this->responseContent());
        $this->assertStringContainsString('id="fieldset-equipment"', $this->responseContent());
    }

    public function testUploadActionWithMultipleFilesFindsTheSuccessfulActivityEvenWhenAnEarlierFileFailedToParse(): void
    {
        $failingFileName = $this->createUnsupportedDummyFileInImportDirectory('unsupported_' . uniqid('', true) . '.unsupportedext');
        $succeedingFileName = $this->copyFixtureIntoImportDirectory('create_test_' . uniqid('', true) . '.fit');
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->requestImportWithoutRegisteredTranslator('/activity/upload?files=' . $failingFileName . ';' . $succeedingFileName);

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('id="activity"', $this->responseContent());
        $this->assertStringContainsString('data-activity-form-is-new="true"', $this->responseContent());
    }

    public function testUploadActionRendersDeclarativeMultiImportSelection(): void
    {
        $firstFile = $this->copyFixtureIntoImportDirectory('create_test_' . uniqid('', true) . '.fit');
        $secondFile = $this->copyFixtureIntoImportDirectory('create_test_' . uniqid('', true) . '.fit', 'fit/FR630-with-lth.fit');
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->requestImportWithoutRegisteredTranslator('/activity/upload?files=' . $firstFile . ';' . $secondFile);

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('id="multi-import-table" data-runalyze-multi-import', $this->responseContent());
        $this->assertStringNotContainsString('var $table =', $this->responseContent());
    }

    public function testUploadActionRejectsFileNamesWithPathTraversal(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->Client->request('GET', '/activity/upload?file=' . urlencode('../composer.json'));

        $this->assertStatusCode(400, $this->Client);
    }

    public function testUploadActionRejectsAnyFileWithPathTraversalInMultipleFileUpload(): void
    {
        $fileName = $this->copyFixtureIntoImportDirectory('create_test_' . uniqid('', true) . '.fit');
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->Client->request('GET', '/activity/upload?files=' . urlencode($fileName . ';../composer.json'));

        $this->assertStatusCode(400, $this->Client);
        $this->assertFileExists($this->importDirectory() . $fileName);
    }

    public function testNewActionRendersTheActivityFormForANewActivity(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->Client->request('POST', '/activity/new');

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('id="activity"', $this->responseContent());
        $this->assertStringContainsString('data-activity-form-is-new="true"', $this->responseContent());
        $this->assertStringContainsString('id="fieldset-general"', $this->responseContent());
        $this->assertStringContainsString('id="fieldset-notes"', $this->responseContent());
        $this->assertStringContainsString('id="fieldset-weather"', $this->responseContent());
        $this->assertStringContainsString('data-activity-fieldset-toggle="SPORT"', $this->responseContent());
        $this->assertStringContainsString('aria-controls="fieldset-sports"', $this->responseContent());
        $this->assertStringContainsString('<button type="button" aria-expanded="true" aria-controls="fieldset-equipment">', $this->responseContent());
        $this->assertStringContainsString('data-activity-fieldset-toggle="WEATHER"', $this->responseContent());
        $this->assertStringContainsString('data-activity-fieldset-toggle=""', $this->responseContent());
        $this->assertStringNotContainsString('Runalyze.toggleFieldset(', $this->responseContent());
    }

    public function testNewActionAcceptsAnExplicitDateQueryParameter(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->Client->request('POST', '/activity/new?date=2024-01-15 08:00:00');

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('id="activity"', $this->responseContent());
    }
}

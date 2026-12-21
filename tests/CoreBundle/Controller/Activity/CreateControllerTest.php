<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Controller\Activity;

use PHPUnit\Framework\Attributes\DataProvider;
use Runalyze\Bundle\CoreBundle\Component\Account\Registration;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Conf;
use Runalyze\Bundle\CoreBundle\Entity\Sport;
use Runalyze\Bundle\CoreBundle\Entity\Training;
use Runalyze\Bundle\CoreBundle\Repository\SportRepository;
use Runalyze\Bundle\CoreBundle\Repository\TrainingRepository;
use Runalyze\Bundle\CoreBundle\Services\Import\ActivityCache;
use Runalyze\Bundle\CoreBundle\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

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
        $account = new Account(1_700_000_000)
            ->setUsername('create_test_' . uniqid('', true))
            ->setMail('create_test_' . uniqid('', true) . '@example.test');

        /** @var UserPasswordHasherInterface $passwordEncoder */
        $passwordEncoder = self::getContainer()->get('security.user_password_hasher');

        $registration = self::getContainer()->get(Registration::class);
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
        return self::getContainer()->getParameter('app.data_directory') . '/import/accounts/' . $this->Account->getId() . '/';
    }

    private function copyFixtureIntoImportDirectory(string $clientFileName, string $fixture = self::FIXTURE_FIT_FILE): string
    {
        $fixtureFitFile = __DIR__ . '/../../../testfiles/' . $fixture;
        $targetPath = $this->importDirectory() . $clientFileName;

        new Filesystem()->copy($fixtureFitFile, $targetPath, true);

        $this->temporaryImportCopies[] = $targetPath;

        return $clientFileName;
    }

    private function createUnsupportedDummyFileInImportDirectory(string $clientFileName): string
    {
        $targetPath = $this->importDirectory() . $clientFileName;

        new Filesystem()->dumpFile($targetPath, 'this file has an extension no parser is registered for');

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

    private function requestImportForm(string $url, bool $ajax = false): void
    {
        if ($ajax) {
            $this->Client->xmlHttpRequest('GET', $url);
        } else {
            $this->Client->request('GET', $url);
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

        $this->requestImportForm('/activity/upload?file=' . $fileName, $ajax);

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

        $this->requestImportForm('/activity/upload?files=' . $failingFileName . ';' . $succeedingFileName);

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('id="activity"', $this->responseContent());
        $this->assertStringContainsString('data-activity-form-is-new="true"', $this->responseContent());
    }

    public function testUploadActionRendersDeclarativeMultiImportSelection(): void
    {
        $firstFile = $this->copyFixtureIntoImportDirectory('create_test_' . uniqid('', true) . '.fit');
        $secondFile = $this->copyFixtureIntoImportDirectory('create_test_' . uniqid('', true) . '.fit', 'fit/FR630-with-lth.fit');
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->requestImportForm('/activity/upload?files=' . $firstFile . ';' . $secondFile);

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('id="multi-import-table" data-runalyze-multi-import', $this->responseContent());
        $this->assertStringNotContainsString('var $table =', $this->responseContent());
    }

    private function activityCache(): ActivityCache
    {
        $cache = self::getContainer()->get(ActivityCache::class);
        $this->assertInstanceOf(ActivityCache::class, $cache);

        return $cache;
    }

    private function activityCount(): int
    {
        $repository = self::getContainer()->get(TrainingRepository::class);
        $this->assertInstanceOf(TrainingRepository::class, $repository);

        return $repository->getNumberOfActivitiesFor($this->Account);
    }

    public function testSingleImportRejectsForeignTokenAndCanStillSaveTheOwnersImport(): void
    {
        $foreignAccount = $this->getDefaultAccount();
        $fileName = $this->copyFixtureIntoImportDirectory('create_test_' . uniqid('', true) . '.fit');
        $this->loginClient($this->Client, $this->Account, 'default');

        $crawler = $this->Client->request('GET', '/activity/upload?file=' . $fileName);
        $this->assertStatusCode(200, $this->Client);

        $formCrawler = $crawler->filter('form#activity');
        $ownerHash = $formCrawler->filter('input[name="activity[temporaryHash]"]')->attr('value');
        $this->assertIsString($ownerHash);

        foreach ($formCrawler->filter('.split-prototype') as $prototypeNode) {
            $prototypeNode->parentNode->removeChild($prototypeNode);
        }

        $form = $formCrawler->form();
        $foreignHash = $this->activityCache()->save(new Training()->setAccount($foreignAccount));

        $form['activity[temporaryHash]'] = $foreignHash;
        $this->Client->submit($form);

        $this->assertStatusCode(400, $this->Client);
        $this->assertSame(0, $this->activityCount());
        $this->assertInstanceOf(Training::class, $this->activityCache()->get($foreignAccount, $foreignHash));
        $this->assertInstanceOf(Training::class, $this->activityCache()->get($this->Account, $ownerHash));

        $form['activity[temporaryHash]'] = $ownerHash;
        $this->Client->submit($form);

        $this->assertStatusCode(200, $this->Client);
        $this->assertSame(1, $this->activityCount());
        $this->assertNull($this->activityCache()->get($this->Account, $ownerHash));
        $this->assertInstanceOf(Training::class, $this->activityCache()->get($foreignAccount, $foreignHash));

        $this->activityCache()->remove($foreignAccount, $foreignHash);
    }

    public function testMultiImportValidatesAllTokensBeforeSavingAndConsumingAnActivity(): void
    {
        $foreignAccount = $this->getDefaultAccount();
        $this->loginClient($this->Client, $this->Account, 'default');
        $crawler = $this->Client->request('GET', '/activity/new');
        $this->assertStatusCode(200, $this->Client);
        $token = $crawler->filter('input[name="activity[_token]"]')->attr('value');
        $this->assertIsString($token);

        $sportRepository = self::getContainer()->get(SportRepository::class);
        $this->assertInstanceOf(SportRepository::class, $sportRepository);
        $sport = $sportRepository->findOneBy([
            'account' => $this->Account,
            'outside' => false,
        ]);
        $this->assertInstanceOf(Sport::class, $sport);

        $activity = new Training()
            ->setAccount($this->Account)
            ->setSport($sport)
            ->setTime(1_700_000_000)
            ->setS(600.0)
            ->setElapsedTime(600.0)
            ->setDistance(2.0);
        $activity->getAdapter()->setActivityIdIfEmpty();

        $ownerHash = $this->activityCache()->save($activity);
        $foreignHash = $this->activityCache()->save(new Training()->setAccount($foreignAccount));

        $this->Client->request('POST', '/activity/multi-import', [
            'multi_importer' => [
                '_token' => $token,
                'activity' => [$ownerHash, $foreignHash],
            ],
        ]);

        $this->assertStatusCode(400, $this->Client);
        $this->assertSame(0, $this->activityCount());
        $this->assertInstanceOf(Training::class, $this->activityCache()->get($this->Account, $ownerHash));
        $this->assertInstanceOf(Training::class, $this->activityCache()->get($foreignAccount, $foreignHash));

        $this->Client->request('POST', '/activity/multi-import', [
            'multi_importer' => [
                '_token' => $token,
                'activity' => [$ownerHash],
            ],
        ]);

        $this->assertStatusCode(200, $this->Client);
        $this->assertSame(1, $this->activityCount());
        $this->assertNull($this->activityCache()->get($this->Account, $ownerHash));
        $this->assertInstanceOf(Training::class, $this->activityCache()->get($foreignAccount, $foreignHash));

        $this->activityCache()->remove($foreignAccount, $foreignHash);
    }

    /**
     * @param array<string, mixed> $selection
     */
    #[DataProvider('invalidMultiImportSelections')]
    public function testMultiImportWithoutValidSelectionsReturnsToUpload(array $selection): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $crawler = $this->Client->request('GET', '/activity/new');
        $this->assertStatusCode(200, $this->Client);
        $token = $crawler->filter('input[name="activity[_token]"]')->attr('value');
        $this->assertIsString($token);

        $this->Client->request('POST', '/activity/multi-import', [
            'multi_importer' => array_merge($selection, [
                '_token' => $token,
            ]),
        ]);

        $this->assertStatusCode(302, $this->Client);
        $this->assertSame('/activity/upload', $this->Client->getResponse()->headers->get('Location'));
        $this->assertSame(0, $this->activityCount());
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function invalidMultiImportSelections(): iterable
    {
        yield 'missing selection' => [[]];
        yield 'nested selection' => [[
            'activity' => [['unexpected']],
        ]];
    }

    public function testUploadActionCannotConsumeAnotherAccountsFile(): void
    {
        $foreignAccount = $this->getDefaultAccount();
        $fileName = 'foreign_' . uniqid('', true) . '.fit';
        $foreignPath = self::getContainer()->getParameter('app.data_directory') . '/import/accounts/' . $foreignAccount->getId() . '/' . $fileName;
        new Filesystem()->copy(__DIR__ . '/../../../testfiles/' . self::FIXTURE_FIT_FILE, $foreignPath);
        $this->temporaryImportCopies[] = $foreignPath;

        $this->loginClient($this->Client, $this->Account, 'default');
        $this->Client->request('GET', '/activity/upload?file=' . $fileName);

        $this->assertStatusCode(400, $this->Client);
        $this->assertFileExists($foreignPath);
        $this->assertStringNotContainsString('id="activity"', $this->responseContent());
    }

    public function testInvalidUploadSelectionsLeaveValidFilesUntouched(): void
    {
        $file = $this->copyFixtureIntoImportDirectory(uniqid('selection-', true) . '.fit');
        $this->loginClient($this->Client, $this->Account, 'default');

        foreach ([
            [
                'file' => $file,
                'files' => $file,
            ],
            [
                'files' => $file . ';' . $file,
            ],
            [
                'files' => $file . ';missing.fit',
            ],
            [
                'file' => [$file],
            ],
            [
                'files' => [$file],
            ],
        ] as $query) {
            $this->Client->request('GET', '/activity/upload', $query);
            $this->assertStatusCode(400, $this->Client);
            $this->assertFileExists($this->importDirectory() . $file);
        }
    }

    public function testUploadUsesTheSameUnicodeNormalizationWhenReadingAndCheckingDuplicates(): void
    {
        if (! class_exists('Normalizer')) {
            $this->markTestSkipped('Unicode normalization is unavailable.');
        }

        $suffix = uniqid('', true) . '.fit';
        $name = $this->copyFixtureIntoImportDirectory("caf\u{00E9}" . $suffix);
        $decomposed = "cafe\u{0301}" . $suffix;
        $this->loginClient($this->Client, $this->Account, 'default');
        $this->Client->request('GET', '/activity/upload', [
            'files' => $name . ';' . $decomposed,
        ]);
        $this->assertStatusCode(400, $this->Client);
        $this->assertFileExists($this->importDirectory() . $name);

        $this->requestImportForm('/activity/upload?file=' . rawurlencode($decomposed));
        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('id="activity"', $this->responseContent());
    }

    public function testSymbolicLinkCannotBeImported(): void
    {
        $file = $this->copyFixtureIntoImportDirectory(uniqid('original-', true) . '.fit');
        $link = $this->importDirectory() . 'link-' . $file;
        $this->temporaryImportCopies[] = $link;
        new Filesystem()->symlink($this->importDirectory() . $file, $link);

        $this->loginClient($this->Client, $this->Account, 'default');
        $this->Client->request('GET', '/activity/upload', [
            'file' => basename($link),
        ]);

        $this->assertStatusCode(400, $this->Client);
        $this->assertFileExists($this->importDirectory() . $file);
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

    public function testNewActivityWithoutAnySportLeadsToTheSportSettings(): void
    {
        $account = $this->getEmptyAccount();
        $this->assertCount(0, $account->getSports());

        $this->loginClient($this->Client, $account, 'default');
        $this->Client->request('GET', '/activity/new');

        $this->assertTrue($this->Client->getResponse()->isRedirect('/settings/sport'));
        $this->Client->followRedirect();
        $this->assertStringContainsString(
            'You need to create a sport before you can add an activity.',
            (string) $this->Client->getResponse()->getContent()
        );
    }
}

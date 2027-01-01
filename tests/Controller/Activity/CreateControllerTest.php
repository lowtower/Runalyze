<?php

declare(strict_types=1);

namespace App\Tests\Controller\Activity;

use App\Component\Account\Gender;
use App\Component\Activity\Value\EnergySource;
use App\Component\Sport\InternalSport;
use App\Entity\Account;
use App\Entity\Conf;
use App\Entity\Sport;
use App\Entity\Training;
use App\Entity\User;
use App\Repository\SportRepository;
use App\Repository\TrainingRepository;
use App\Services\Import\ActivityCache;
use App\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Form;
use Symfony\Component\Filesystem\Filesystem;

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
        new Filesystem()->remove($this->temporaryImportCopies);

        parent::tearDown();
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
        $fixtureFitFile = __DIR__ . '/../../testfiles/' . $fixture;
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
        $this->assertCount(1, $this->Client->getCrawler()->filter('#main #upload-container'));
        $this->assertCount(1, $this->Client->getCrawler()->filter('#panels'));
        $this->assertCount(1, $this->Client->getCrawler()->filter('#file-upload input[type="file"][multiple][data-extensions^=".csv,.fit,"]'));
    }

    public function testCreateActionFallsBackToUploadFormWhenModeIsGarmin(): void
    {
        $this->setTrainingCreateMode('garmin');
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->Client->request('GET', '/activity/add');

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('id="upload-container"', $this->responseContent());
        $this->assertStringContainsString('data-runalyze-activity-upload', $this->responseContent());
        $this->assertCount(1, $this->Client->getCrawler()->filter('#file-upload input[type="file"][multiple][data-extensions^=".csv,.fit,"]'));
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

    public function testNewActivityFormProvidesTheEnergyModelForCompleteAthleteData(): void
    {
        $this->Account->setGender(Gender::Male)
            ->setBirthyear(1990);
        $entityManager = $this->getEntityManager();
        $entityManager->persist(new User()
            ->setAccount($this->Account)
            ->setTime(1_700_000_000)
            ->setWeight(75.0));
        $entityManager->flush();
        $this->loginClient($this->Client, $this->Account, 'default');

        $crawler = $this->Client->request('GET', '/activity/new');

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('"slope":', (string) $crawler->filter('#activity')->attr('data-activity-form-heart-rate-energy-model'));
    }

    public function testUploadActionWithoutFileOrFilesParameterShowsTheUploadForm(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->Client->request('GET', '/activity/upload');

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('id="upload-container"', $this->responseContent());
        $this->assertStringContainsString('data-upload-endpoint=', $this->responseContent());
        $this->assertStringContainsString('data-import-url=', $this->responseContent());
        $this->assertCount(1, $this->Client->getCrawler()->filter('#file-upload input[type="file"][multiple][data-extensions^=".csv,.fit,"]'));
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

        $url = '/activity/upload?files=' . $firstFile . ';' . $secondFile;
        $this->requestImportForm($url);

        $this->assertStatusCode(200, $this->Client);
        $selection = $this->Client->getCrawler()->filter('#multi-import-table[data-runalyze-multi-import] tbody input[type="checkbox"][aria-label]');
        $this->assertCount(2, $selection);
        $this->assertCount(2, $selection->filter('[checked]'));
        $this->assertStringNotContainsString('var $table =', $this->responseContent());

        $hash = $selection->first()->attr('value');
        $token = $this->Client->getCrawler()->filter('input[name="multi_importer[_token]"]')->attr('value');
        $this->assertIsString($hash);
        $this->assertIsString($token);
        $this->Client->request('POST', '/activity/multi-import', [
            'multi_importer' => [
                '_token' => $token,
                'activity' => [$hash],
            ],
        ]);
        $this->assertStatusCode(302, $this->Client);
        $this->assertSame(1, $this->activityCount());

        $firstFile = $this->copyFixtureIntoImportDirectory('create_test_' . uniqid('', true) . '.fit');
        $secondFile = $this->copyFixtureIntoImportDirectory('create_test_' . uniqid('', true) . '.fit', 'fit/FR630-with-lth.fit');
        $this->requestImportForm('/activity/upload?files=' . $firstFile . ';' . $secondFile);
        $this->assertStatusCode(200, $this->Client);
        $table = $this->Client->getCrawler()->filter('#multi-import-table');
        $this->assertCount(1, $table->filter('tbody tr.possible-duplicate input[type="checkbox"]:not([checked])'));
        $this->assertCount(1, $table->filter('tbody tr:not(.possible-duplicate) input[type="checkbox"][checked]'));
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
            $prototypeNode->parentNode?->removeChild($prototypeNode);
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

        $this->assertSame('/dashboard', $this->Client->getResponse()->headers->get('Location'));
        $this->assertSame(1, $this->activityCount());
        $this->assertNull($this->activityCache()->get($this->Account, $ownerHash));
        $this->assertInstanceOf(Training::class, $this->activityCache()->get($foreignAccount, $foreignHash));

        $this->activityCache()->remove($foreignAccount, $foreignHash);
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function testMultiImportValidatesAllTokensBeforeSavingAndConsumingAnActivity(bool $ajax): void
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
        ], [], $ajax ? [
            'HTTP_X-Requested-With' => 'XMLHttpRequest',
        ] : []);

        if ($ajax) {
            $this->assertStatusCode(200, $this->Client);
            $this->assertCount(1, $this->Client->getCrawler()->filter('template[data-runalyze-command="close-overlay"]'));
        } else {
            $this->assertStatusCode(302, $this->Client);
            $this->assertSame('/dashboard', $this->Client->getResponse()->headers->get('Location'));
        }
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
        new Filesystem()->copy(__DIR__ . '/../../testfiles/' . self::FIXTURE_FIT_FILE, $foreignPath);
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
        $this->assertCount(5, $this->Client->getCrawler()->filter('#fieldset-weather template[data-weather-attribution]'));
        $this->assertSame('', $this->Client->getCrawler()->filter('.weatherdata-source')->text());
        $this->assertStringContainsString('data-activity-fieldset-toggle="SPORT"', $this->responseContent());
        $this->assertStringContainsString('aria-controls="fieldset-sports"', $this->responseContent());
        $this->assertSame('true', $this->Client->getCrawler()->filter('#fieldset-equipment > legend > button')->attr('aria-expanded'));
        $this->assertStringContainsString('data-activity-fieldset-toggle="WEATHER"', $this->responseContent());
        $this->assertStringContainsString('data-activity-fieldset-toggle=""', $this->responseContent());
        $this->assertStringNotContainsString('Runalyze.toggleFieldset(', $this->responseContent());
        $this->assertSame(
            ['not_possible', 'no_data', 'auth_failed', 'rate_limited', 'request_failed', 'too_old'],
            array_keys(json_decode((string) $this->Client->getCrawler()->filter('#activity')->attr('data-activity-form-weather-reasons'), true, flags: JSON_THROW_ON_ERROR))
        );
        $this->assertSame('Choose tag(s)', $this->Client->getCrawler()->filter('#activity_tag')->attr('data-placeholder'));
    }

    public function testNewActionAcceptsAnExplicitDateQueryParameter(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->Client->request('POST', '/activity/new?date=2024-01-15 08:00:00');

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('id="activity"', $this->responseContent());
    }

    #[\PHPUnit\Framework\Attributes\TestWith(['invalid'])]
    #[\PHPUnit\Framework\Attributes\TestWith(['2026-13-45'])]
    public function testNewActionUsesTheCurrentDateForAnInvalidDateParameter(string $date): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $expected = $this->Client->request('GET', '/activity/new')->filter('#activity_time_date')->attr('value');

        $crawler = $this->Client->request('GET', '/activity/new?date=' . $date);

        $this->assertStatusCode(200, $this->Client);
        $this->assertNotEmpty($expected);
        $this->assertSame($expected, $crawler->filter('#activity_time_date')->attr('value'));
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

    #[TestWith([false])]
    #[TestWith([true])]
    public function testSuccessfulActivityCreationReturnsToTheAppropriateLayout(bool $ajax): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $form = $this->activityFormFrom($this->Client->request('GET', '/activity/new'));
        $this->Client->submit($form, [
            'activity[s]' => '30:00',
        ], $ajax ? [
            'HTTP_X-Requested-With' => 'XMLHttpRequest',
        ] : []);

        $this->assertSame(1, $this->activityCount());
        if ($ajax) {
            $this->assertStatusCode(200, $this->Client);
            $this->assertCount(1, $this->Client->getCrawler()->filter('template[data-runalyze-command="close-overlay"]'));
        } else {
            $this->assertStatusCode(302, $this->Client);
            $this->assertSame('/dashboard', $this->Client->getResponse()->headers->get('Location'));
            $this->assertStringContainsString('The activity has been successfully created.', $this->Client->followRedirect()->text());
            $week = $this->Client->xmlHttpRequest('GET', '/dashboard/week');
            $this->assertCount(0, $week->filter('template[data-runalyze-command="reload-content"]'));
        }
    }

    public function testNewActivityIsSavedWithRouteAndRaceResult(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $form = $this->activityFormFrom($this->Client->request('GET', '/activity/new'));

        $this->Client->submit($form, [
            'activity[s]' => '50:00',
            'activity[distance]' => '10',
            'activity[elevation]' => '80',
            'activity[title]' => 'City run',
            'activity[routename]' => 'Around the lake',
            'activity[is_race]' => '1',
        ]);

        $this->assertSame('/dashboard', $this->Client->getResponse()->headers->get('Location'));
        $activity = $this->getEntityManager()->getRepository(Training::class)->findOneBy([
            'account' => $this->Account,
        ]);
        $this->assertInstanceOf(Training::class, $activity);
        $this->assertSame('Around the lake', $activity->getRoute()?->getName());
        $this->assertSame(80, $activity->getRoute()->getElevation());
        $this->assertSame('City run', $activity->getRaceresult()?->getName());
        $this->assertSame(3000.0, $activity->getRaceresult()->getOfficialTime());
        $this->assertSame(10.0, $activity->getRaceresult()->getOfficialDistance());
    }

    public function testUnexpectedFieldIsReportedInsteadOfSilentlyDiscardingTheActivity(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $values = $this->activityFormFrom($this->Client->request('GET', '/activity/new'))->getPhpValues();
        $values['activity']['s'] = '50:00';
        $values['activity']['splits'] = [[
            'distance' => '1.00',
            'duration' => '6:00',
            'unexpected' => 'R',
        ]];

        $page = $this->Client->request('POST', '/activity/new', $values);

        $this->assertStringContainsString('This form should not contain extra fields.', $page->filter('form#activity')->text());
        $this->assertSame(0, $this->activityCount());
    }

    public function testCollapsedSectionIsOpenedIfItContainsAnError(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $this->getEntityManager()
            ->getRepository(Conf::class)
            ->updateOrInsert($this->Account, 'activity-form', 'FORMULAR_SHOW_GENERAL', 'false');
        $page = $this->Client->request('GET', '/activity/new');

        $this->assertSame('false', $page->filter('#fieldset-general > legend > button')->attr('aria-expanded'));

        $page = $this->Client->submit($this->activityFormFrom($page), [
            'activity[s]' => 'invalid',
        ]);

        $this->assertSame('true', $page->filter('#fieldset-general > legend > button')->attr('aria-expanded'));
        $this->assertCount(1, $page->filter('#fieldset-general #activity_s_error1'));
    }

    public function testMultiImportCanContinueWithTheMultiEditor(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $token = $this->Client->request('GET', '/activity/new')->filter('input[name="activity[_token]"]')->attr('value');
        $activity = new Training()
            ->setAccount($this->Account)
            ->setSport($this->findSportOf($this->Account, InternalSport::Running))
            ->setTime(1_700_000_000)
            ->setS(600.0);

        $this->Client->request('POST', '/activity/multi-import', [
            'multi_importer' => [
                '_token' => $token,
                'activity' => [$this->activityCache()->save($activity)],
                'show_multi_editor' => '1',
            ],
        ]);

        $saved = $this->getEntityManager()->getRepository(Training::class)->findOneBy([
            'account' => $this->Account,
        ]);
        $this->assertInstanceOf(Training::class, $saved);
        $this->assertTrue($this->Client->getResponse()->isRedirect('/activity/multi-editor?ids=' . $saved->getId()));
    }

    #[DataProvider('uploadParameters')]
    public function testUploadFollowsThePauseDetectionSetting(string $parameter): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $durations = [];

        foreach (['true', 'false'] as $setting) {
            $this->getEntityManager()
                ->getRepository(Conf::class)
                ->updateOrInsert($this->Account, 'activity-form', 'DETECT_PAUSES', $setting);
            $fileName = $this->copyFixtureIntoImportDirectory('create_test_' . uniqid('', true) . '.tcx', 'tcx/Wrong-time-zone-by-polar.tcx');

            $crawler = $this->Client->request('GET', '/activity/upload?' . $parameter . '=' . $fileName);

            $this->assertStatusCode(200, $this->Client);
            $durations[$setting] = $crawler->filter('#activity_s')->attr('value');
        }

        $this->assertSame([
            'true' => '29:19',
            'false' => '32:01',
        ], $durations);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function uploadParameters(): iterable
    {
        yield 'single file' => ['file'];
        yield 'list of files' => ['files'];
    }

    public function testUnreadableFileLeadsBackToTheUploadForm(): void
    {
        $fileName = $this->createUnsupportedDummyFileInImportDirectory('create_test_' . uniqid('', true) . '.xyz');
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->Client->request('GET', '/activity/upload?file=' . $fileName);

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString($fileName . ': The file format is not supported, or the file contains no activity data.', $this->responseContent());
        $this->assertStringNotContainsString('id="activity"', $this->responseContent());
        $this->assertSame(0, $this->activityCount());
    }

    private function activityFormFrom(Crawler $page): Form
    {
        $formCrawler = $page->filter('form#activity');
        foreach ($formCrawler->filter('.split-prototype') as $prototypeNode) {
            $prototypeNode->parentNode?->removeChild($prototypeNode);
        }

        return $formCrawler->form();
    }

    #[TestWith(['manual', EnergySource::Manual])]
    #[TestWith(['estimated', EnergySource::Estimated])]
    #[TestWith(['', null])]
    #[TestWith(['unknown', null])]
    public function testSourceOfTheEnergyIsSaved(string $submitted, ?EnergySource $expected): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $form = $this->activityFormFrom($this->Client->request('GET', '/activity/new'));

        $this->Client->submit($form, [
            'activity[s]' => '50:00',
            'activity[kcal]' => '512',
            'activity[kcalSource]' => $submitted,
        ]);

        $activity = $this->getEntityManager()->getRepository(Training::class)->findOneBy([
            'account' => $this->Account,
        ]);
        $this->assertSame(512, $activity?->getKcal());
        $this->assertSame($expected, $activity->getKcalSource());
    }
}

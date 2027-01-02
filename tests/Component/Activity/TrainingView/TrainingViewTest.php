<?php

declare(strict_types=1);

namespace App\Tests\Component\Activity\TrainingView;

use App\Component\Account\Gender;
use App\Component\Activity\AccountActivityViewSettings;
use App\Component\Activity\ActivityPresentationContext;
use App\Component\Activity\DbalActivityPresentationDataProvider;
use App\Component\Activity\Export\File\AbstractFileExporter;
use App\Component\Activity\TrainingView\Section\SectionMiscellaneousRow;
use App\Component\Activity\TrainingView\TrainingView;
use App\Component\Activity\Value\EnergySource;
use App\Component\Activity\Value\TrainingBenefit;
use App\Component\Activity\Weather\WeatherSource;
use App\Component\Configuration\Parameter\ActivityPlotMode;
use App\Component\Configuration\Parameter\ActivityRoutePrivacy;
use App\Component\Configuration\Parameter\DistanceUnitSystem;
use App\Component\Configuration\Parameter\HeartRateUnit;
use App\Component\Configuration\Parameter\PaceAxisType;
use App\Component\Configuration\Parameter\TemperatureUnit;
use App\Component\Configuration\Parameter\WeekStart;
use App\Component\Configuration\RunalyzeConfigurationList;
use App\Component\Date\LocalTime;
use App\Component\Running\RunningAgeGradeLookup;
use App\Component\Sport\InternalSport;
use App\Component\Unit\PaceUnit;
use App\Entity\Account;
use App\Services\Activity\AgeGradeLookup;
use App\Tests\Component\Activity\RendersApplicationTemplatesTrait;
use App\Tests\Fake\FakeTranslator;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use ReflectionProperty;
use Runalyze\AgeGrade\Table\FemaleTable;
use Runalyze\AgeGrade\Table\FemaleTrackTable;
use Runalyze\AgeGrade\Table\MaleTable;
use Runalyze\AgeGrade\Table\MaleTrackTable;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Group('requiresKernel')]
#[Group('requiresDoctrine')]
#[Group('dependsOnOldDatabase')]
final class TrainingViewTest extends KernelTestCase
{
    use RendersApplicationTemplatesTrait;

    private const int ACCOUNT_ID = 234567;

    private const string USERNAME = 'training_view_test';

    private const int SPORT_ID = 765432;

    private const int TRAINING_ID = 1234567;

    private const int NEXT_TRAINING_ID = 1234568;

    private Connection $connection;

    private string $tablePrefix;

    protected function setUp(): void
    {
        parent::setUp();

        $container = self::getContainer();
        /** @var Connection $connection */
        $connection = $container->get('doctrine.dbal.unittest_connection');
        $this->connection = $connection;
        $prefix = $container->getParameter('database_prefix.unittest');
        $this->assertIsString($prefix);
        $this->tablePrefix = $prefix;
        $this->connection->beginTransaction();

        $this->insertAccount();
        $this->insertSport();
        $this->insertTraining(self::TRAINING_ID, '2020-01-15 10:00:00');
    }

    protected function tearDown(): void
    {
        try {
            if (isset($this->connection) && $this->connection->isTransactionActive()) {
                $this->connection->rollBack();
            }
        } finally {
            parent::tearDown();
        }
    }

    public function testAccountSettingsAndAgeGradeLookupUseExplicitAccounts(): void
    {
        $translator = new FakeTranslator();
        $firstSettings = new AccountActivityViewSettings(new RunalyzeConfigurationList($translator, [
            'data.HF_MAX' => '190',
            'data.HF_REST' => '50',
        ]));
        $secondSettings = new AccountActivityViewSettings(new RunalyzeConfigurationList($translator, [
            'data.HF_MAX' => '175',
            'data.HF_REST' => '65',
            'vo2max.VO2MAX_MANUAL_VALUE' => '45',
        ]));
        $firstAccount = new Account(1_700_000_000)->setGender(Gender::Male)->setBirthyear(1990);
        $secondAccount = new Account(1_700_000_000)->setGender(Gender::Female)->setBirthyear(1985);
        $tokenStorage = $this->createMock(TokenStorageInterface::class);
        $tokenStorage->expects($this->never())->method('getToken');
        $ageGradeLookup = new AgeGradeLookup($tokenStorage, new MockClock());

        $first = $firstSettings->athlete();
        $second = $secondSettings->athlete();

        $this->assertNotSame($first, $second);
        $this->assertSame(190, $first->maximalHR);
        $this->assertSame(50, $first->restingHR);
        $this->assertSame(175, $second->maximalHR);
        $this->assertSame(65, $second->restingHR);
        $this->assertSame(45.0, $secondSettings->currentVO2maxShape());
        $this->assertEquals(new RunningAgeGradeLookup(new MaleTable(), new MaleTrackTable(), 35), $ageGradeLookup->getLookup($firstAccount, 2025));
        $this->assertEquals(new RunningAgeGradeLookup(new FemaleTable(), new FemaleTrackTable(), 40), $ageGradeLookup->getLookup($secondAccount, 2025));
    }

    public function testThatTheActivityViewProvidesTitleToolbarNavigationAndSections(): void
    {
        $data = $this->trainingViewFor(self::TRAINING_ID)->templateData();

        $this->assertFalse($data['is_shared']);
        $this->assertSame('Running: My Test Activity', $data['title']);

        $this->assertSame(self::TRAINING_ID, $data['toolbar']['activity_id']);
        $this->assertNull($data['toolbar']['share_menu']);
        $this->assertTrue($data['show_navigation']);
        $this->assertNull($data['previous_activity_id']);
        $this->assertSame(self::NEXT_TRAINING_ID, $data['next_activity_id']);

        $this->assertThatTheOverviewAndSectionsAreProvided($data);
        $this->assertArrayNotHasKey('plots_js', $data);
    }

    public function testPrivateViewRetainsProvidedShareMenuAndBothNavigationLinks(): void
    {
        $translator = new FakeTranslator();
        $context = $this->presentationContext(self::TRAINING_ID, translator: $translator);
        $shareMenu = [
            'publicUrl' => 'https://example.test/shared/1',
            'exporters' => [],
        ];
        $data = new TrainingView(
            $context,
            $translator,
            $shareMenu,
            previousActivityId: self::TRAINING_ID - 1,
            nextActivityId: self::NEXT_TRAINING_ID
        )->templateData();

        $this->assertSame($shareMenu, $data['toolbar']['share_menu']);
        $this->assertSame(self::TRAINING_ID - 1, $data['previous_activity_id']);
        $this->assertSame(self::NEXT_TRAINING_ID, $data['next_activity_id']);
    }

    public function testThatTheSharedActivityViewOmitsThePrivateToolbarAndNavigation(): void
    {
        $data = $this->trainingViewFor(self::TRAINING_ID, isShared: true)->templateData();

        $this->assertTrue($data['is_shared']);

        $this->assertNull($data['toolbar']);
        $this->assertFalse($data['show_navigation']);
        $this->assertNull($data['week_url']);

        $this->assertThatTheOverviewAndSectionsAreProvided($data);
    }

    public function testThatASharedActivityKeepsTheNavigationOfASignedInViewer(): void
    {
        $translator = new FakeTranslator();
        $data = new TrainingView(
            $this->presentationContext(self::TRAINING_ID, isShared: true, translator: $translator),
            $translator,
            nextActivityId: self::NEXT_TRAINING_ID
        )->templateData();

        $this->assertTrue($data['show_navigation']);
        $this->assertNull($data['previous_activity_id']);
        $this->assertSame(self::NEXT_TRAINING_ID, $data['next_activity_id']);
    }

    public function testTheOverviewStartsWithTheDistanceAndOmitsMissingValues(): void
    {
        $overview = $this->trainingViewFor(self::TRAINING_ID)->templateData()['overview'];

        $this->assertSame('Distance', $overview[0]['info']);
        $this->assertNotContains('-', array_column($overview, 'value'));
        $this->assertNotContains('Elapsed time', array_column($overview, 'info'));
    }

    public function testTheOverviewOfAnActivityWithoutDistanceStartsWithTheTime(): void
    {
        $this->connection->update($this->tablePrefix . 'training', [
            'distance' => 0,
        ], [
            'id' => self::TRAINING_ID,
        ]);

        $labels = array_column($this->trainingViewFor(self::TRAINING_ID)->templateData()['overview'], 'info');

        $this->assertSame('Time', $labels[0]);
        $this->assertNotContains('avg. Pace', $labels);
    }

    public function testAnActivityWithoutRecordedDataOffersNoTools(): void
    {
        $this->assertSame([], $this->trainingViewFor(self::TRAINING_ID)->templateData()['toolbar']['tools']);
    }

    public function testACompleteActivityOffersAllToolsAndFileExporters(): void
    {
        $this->storeCompleteActivity();
        $this->connection->executeStatement('UPDATE `' . $this->tablePrefix . 'training` SET `vo2max` = 45 WHERE `id` = ?', [self::TRAINING_ID]);
        $toolbar = $this->trainingViewFor(self::TRAINING_ID)->templateData()['toolbar'];

        $this->assertEqualsCanonicalizing(['splits', 'vo2max', 'elevation', 'climb_score', 'time_series', 'sub_segments'], $toolbar['tools']);
        $this->assertEqualsCanonicalizing(
            ['tcx', 'gpx', 'kml', 'fitlog'],
            array_map(static fn (AbstractFileExporter $exporter): string => $exporter->extension(), $toolbar['exporters'])
        );
    }

    public function testSharedNotesHideCreationAndModificationTimesButRetainActivityNotes(): void
    {
        $created = 1579082400;
        $edited = 1579168800;
        $this->connection->executeStatement('UPDATE `' . $this->tablePrefix . 'training` SET `created` = ?, `edited` = ?, `notes` = ? WHERE `id` = ?', [$created, $edited, 'Public activity notes', self::TRAINING_ID]);

        $translator = new FakeTranslator();
        $private = $this->presentationContext(self::TRAINING_ID, translator: $translator);
        $shared = $this->presentationContext(self::TRAINING_ID, isShared: true, translator: $translator);

        $privateData = new SectionMiscellaneousRow($private, true, $translator)->templateData();
        $privateNotes = array_column($privateData['plot']['tabs'], 'table', 'key')['notes'];
        $this->assertSame(
            sprintf('You created this training on <strong>%s</strong> at <strong>%s</strong>.', date('d.m.Y', $created), date('H:i', $created)),
            (string) $privateNotes['created']
        );
        $this->assertSame(
            sprintf('Last modification on <strong>%s</strong> at <strong>%s</strong>.', date('d.m.Y', $edited), date('H:i', $edited)),
            (string) $privateNotes['modified']
        );

        $sharedData = new SectionMiscellaneousRow($shared, true, $translator)->templateData();
        $sharedNotes = array_column($sharedData['plot']['tabs'], 'table', 'key')['notes'];
        $this->assertNull($sharedNotes['created']);
        $this->assertNull($sharedNotes['modified']);
        $this->assertSame('Public activity notes', $privateNotes['notes']);
        $this->assertSame($privateNotes['notes'], $sharedNotes['notes']);
    }

    #[TestWith([false, 'search?get=true&partner=Anna+%2B+Ben&opt[partner]=like'])]
    #[TestWith([true, null])]
    public function testOnlyTheOwnerCanSearchForTrainingPartners(bool $isShared, ?string $url): void
    {
        $this->connection->update($this->tablePrefix . 'training', [
            'partner' => 'Anna + Ben, <b>Chris</b>',
        ], [
            'id' => self::TRAINING_ID,
        ]);
        $translator = new FakeTranslator();
        $context = $this->presentationContext(self::TRAINING_ID, isShared: $isShared, translator: $translator);
        $data = new SectionMiscellaneousRow($context, true, $translator)->templateData();
        $partners = array_column($data['info']['boxed_values'], 'value', 'info')['Training partner'];

        $this->assertSame(['Anna + Ben', '<b>Chris</b>'], array_column($partners, 'text'));
        $this->assertSame($url, $partners[0]['url']);
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function testACompleteActivityRendersItsValuesMapAndMessages(bool $isShared): void
    {
        $this->storeCompleteActivity();
        $this->connection->update($this->tablePrefix . 'sport', [
            'speed' => PaceUnit::KilometerPerHour->value,
        ], [
            'id' => self::SPORT_ID,
        ]);
        $this->connection->update($this->tablePrefix . 'training', [
            'vo2max' => 45,
            'pulse_avg' => 150,
            'pulse_max' => 210,
            'pulse_avg_active' => 155,
            'elevation' => 20,
            'climb_score' => 3.4,
            'percentage_hilly' => 0.5,
            'cadence' => 85,
            'stride_length' => 100,
            'power' => 250,
            'is_power_calculated' => 1,
            'total_strokes' => 46,
            'swolf' => 50,
            'total_cycles' => 77,
            'avg_respiration_rate' => 30,
            'fit_training_effect' => 3.1,
            'fit_anaerobic_training_effect' => 1.2,
        ], [
            'id' => self::TRAINING_ID,
        ]);
        $page = $this->renderedSections(new RunalyzeConfigurationList(new FakeTranslator(), [
            'activity-view.TRAINING_PLOT_MODE' => ActivityPlotMode::PACE_HR_ELEVATION,
            'activity-view.TRAINING_MAP_SHOW_FIRST' => 'true',
            'data.HF_MAX' => '190',
            'data.HF_REST' => '60',
        ]), $isShared);
        $values = [];
        $page->filter('dl > div:has(> dt)')->each(static function (Crawler $box) use (&$values): void {
            $values[$box->filter('dt > span')->text('')] = $box->filter('dd')->text();
        });

        $this->assertSame('250 W', $values['Ø Power']);
        $this->assertSame('155 bpm', $values['Ø Heart rate active']);
        $this->assertSame('30 brpm', $values['Ø Respiration rate']);
        $this->assertSame('77', $values['Cycles']);
        $this->assertSame('46', $values['Strokes']);
        $this->assertSame('Test route', $values['Course']);
        $this->assertArrayHasKey('VO2max', $values);
        $this->assertCount(1, $page->filter('dd .fa-bolt[title="This value has been calculated."]'));
        $this->assertCount(1, $page->filter('#training-map script, #training-map [id^="map-"]')->first());
        $this->assertStringContainsString('Elevation data were corrected.', $page->text());
        $this->assertCount($isShared ? 0 : 1, $page->filter('.fa-exclamation-circle.minus'));
        $this->assertSame(
            $isShared ? [] : ['activity/' . self::TRAINING_ID . '/vo2max-info', 'activity/' . self::TRAINING_ID . '/elevation-info'],
            $page->filter('ul > li > a:not(.window)[href$="/vo2max-info"], ul > li > a:not(.window)[href$="/elevation-info"]')->extract(['href'])
        );
    }

    private function renderedSections(RunalyzeConfigurationList $configuration, bool $isShared): Crawler
    {
        $html = '';

        foreach ($this->trainingViewFor(self::TRAINING_ID, $isShared, $configuration)->templateData()['sections'] as $section) {
            $html .= $this->renderTemplate('activity/training_view/section.html.twig', $section);
        }

        return new Crawler('<body>' . $html . '</body>');
    }

    public function testTheMapPrivacySettingAppliesToTheSharedView(): void
    {
        $translator = new FakeTranslator();
        $configuration = new RunalyzeConfigurationList($translator, [
            'privacy.TRAINING_MAP_PUBLIC_MODE' => ActivityRoutePrivacy::NEVER,
        ]);
        $shared = $this->presentationContext(self::TRAINING_ID, isShared: true, translator: $translator, configuration: $configuration);
        $private = $this->presentationContext(self::TRAINING_ID, translator: $translator, configuration: $configuration);

        $this->assertTrue($shared->hideMap());
        $this->assertFalse($private->hideMap());

        $configuration->set('privacy.TRAINING_MAP_PUBLIC_MODE', ActivityRoutePrivacy::RACE);
        $this->assertTrue($shared->hideMap());

        $configuration->set('privacy.TRAINING_MAP_PUBLIC_MODE', ActivityRoutePrivacy::ALWAYS);
        $this->assertFalse($shared->hideMap());
    }

    #[TestWith([ActivityPlotMode::SEPERATED])]
    #[TestWith([ActivityPlotMode::PACE_HR_ELEVATION])]
    public function testTheRouteNameIsHiddenTogetherWithTheMap(string $plotMode): void
    {
        $this->storeCompleteActivity();
        $configuration = new RunalyzeConfigurationList(new FakeTranslator(), [
            'activity-view.TRAINING_PLOT_MODE' => $plotMode,
            'privacy.TRAINING_MAP_PUBLIC_MODE' => ActivityRoutePrivacy::NEVER,
        ]);
        $sectionsFor = fn (bool $isShared): string => json_encode($this->trainingViewFor(self::TRAINING_ID, $isShared, $configuration)->templateData()['sections'], JSON_THROW_ON_ERROR);

        $this->assertStringContainsString('Test route', $sectionsFor(false));
        $this->assertStringNotContainsString('Test route', $sectionsFor(true));

        $configuration->set('privacy.TRAINING_MAP_PUBLIC_MODE', ActivityRoutePrivacy::ALWAYS);

        $this->assertStringContainsString('Test route', $sectionsFor(true));
    }

    public function testExplicitActivityConfigurationControlsPresentationAndMapPrivacy(): void
    {
        $translator = new FakeTranslator();
        $owner = new RunalyzeConfigurationList($translator, [
            'general.DISTANCE_UNIT_SYSTEM' => 'imperial',
            'general.WEEK_START' => '0',
            'activity-view.TRAINING_DECIMALS' => '2',
            'privacy.TRAINING_MAP_PUBLIC_MODE' => ActivityRoutePrivacy::NEVER,
        ]);
        $viewer = new RunalyzeConfigurationList($translator, [
            'general.DISTANCE_UNIT_SYSTEM' => 'metric',
            'general.WEEK_START' => '1',
            'activity-view.TRAINING_DECIMALS' => '1',
            'privacy.TRAINING_MAP_PUBLIC_MODE' => ActivityRoutePrivacy::ALWAYS,
        ]);
        $sharedOwner = $this->presentationContext(self::TRAINING_ID, isShared: true, translator: $translator, configuration: $owner);
        $sharedViewer = $this->presentationContext(self::TRAINING_ID, isShared: true, translator: $translator, configuration: $viewer);
        $private = $this->presentationContext(self::TRAINING_ID, translator: $translator, configuration: $owner);

        $this->assertTrue($sharedOwner->hideMap());
        $this->assertFalse($sharedViewer->hideMap());
        $this->assertFalse($private->hideMap());
        $this->assertSame("6.21\u{A0}mi", $sharedOwner->dataview()->distance());
        $this->assertStringEndsWith("\u{A0}km", $sharedViewer->dataview()->distance());
        $this->assertSame("6.21\u{A0}mi", $sharedOwner->dataview()->distance());
        $this->assertSame($owner, (clone $private)->configuration());

        $data = new TrainingView($private, $translator)->templateData();

        $this->assertStringContainsString('start=' . gmmktime(0, 0, 0, 1, 12, 2020), (string) $data['week_url']);
        $this->assertTrue($sharedOwner->hideMap());
    }

    public function testWeekLinkUsesPresentationSettingsWithoutConfigurationList(): void
    {
        $translator = new FakeTranslator();
        $configuration = new RunalyzeConfigurationList($translator, [
            'general.WEEK_START' => '0',
        ]);
        $context = new class(self::TRAINING_ID, self::ACCOUNT_ID, $translator, new DbalActivityPresentationDataProvider($this->connection, self::ACCOUNT_ID, $this->tablePrefix, $translator, $configuration), new AccountActivityViewSettings($configuration), new DateTimeZone('UTC')) extends ActivityPresentationContext {
            #[\Override]
            public function configuration(): ?RunalyzeConfigurationList
            {
                return null;
            }
        };

        $sunday = new TrainingView($context, $translator)->templateData();

        $configuration->set('general.WEEK_START', (string) WeekStart::MONDAY);
        $monday = new TrainingView($context, $translator)->templateData();

        $this->assertStringContainsString('start=' . gmmktime(0, 0, 0, 1, 12, 2020), (string) $sunday['week_url']);
        $this->assertStringContainsString('start=' . gmmktime(0, 0, 0, 1, 13, 2020), (string) $monday['week_url']);
    }

    public function testWeatherUsesPresentationSettingsWithoutConfigurationList(): void
    {
        $this->connection->executeStatement('UPDATE `' . $this->tablePrefix . 'training` SET `temperature` = ?, `wind_speed` = ?, `wind_deg` = ?, `humidity` = ?, `pressure` = ?, `weather_source` = ? WHERE `id` = ?', [10, 16, 90, 60, 1013, WeatherSource::DatabaseCache->value, self::TRAINING_ID]);
        $translator = new FakeTranslator();
        $configuration = new RunalyzeConfigurationList($translator, [
            'general.TEMPERATURE_UNIT' => TemperatureUnit::FAHRENHEIT,
            'general.DISTANCE_UNIT_SYSTEM' => DistanceUnitSystem::IMPERIAL,
        ]);
        $context = new class(self::TRAINING_ID, self::ACCOUNT_ID, $translator, new DbalActivityPresentationDataProvider($this->connection, self::ACCOUNT_ID, $this->tablePrefix, $translator, $configuration), new AccountActivityViewSettings($configuration), new DateTimeZone('UTC')) extends ActivityPresentationContext {
            #[\Override]
            public function configuration(): ?RunalyzeConfigurationList
            {
                return null;
            }
        };
        $weatherCache = new ReflectionProperty($context->activity(), 'Weather');
        $this->assertNull($weatherCache->getValue($context->activity()));

        $data = new SectionMiscellaneousRow($context, true, $translator)->templateData();
        $values = array_column($data['info']['boxed_values'], null, 'info');
        $this->assertSame('50', $values['Temperature']['value']);
        $this->assertSame(TemperatureUnit::FAHRENHEIT, $values['Temperature']['unit']);
        $this->assertSame('10', $values['Wind Speed']['value']);
        $this->assertSame('mph', $values['Wind Speed']['unit']);
        $this->assertSame('E / 90', $values['Wind Degree']['value']);
        $this->assertSame('°', $values['Wind Degree']['unit']);
        $this->assertSame('60', $values['Humidity']['value']);
        $this->assertSame('%', $values['Humidity']['unit']);
        $this->assertSame('1013', $values['Pressure']['value']);
        $this->assertSame('hpa', $values['Pressure']['unit']);
        $this->assertSame('Source of weather data: internal database', (string) $data['info']['footer_messages'][0]->text);
        $this->assertNull($weatherCache->getValue($context->activity()));

        $configuration->set('general.TEMPERATURE_UNIT', TemperatureUnit::CELSIUS);
        $configuration->set('general.DISTANCE_UNIT_SYSTEM', DistanceUnitSystem::METRIC);

        $data = new SectionMiscellaneousRow($context, true, $translator)->templateData();
        $values = array_column($data['info']['boxed_values'], null, 'info');
        $this->assertSame('10', $values['Temperature']['value']);
        $this->assertSame(TemperatureUnit::CELSIUS, $values['Temperature']['unit']);
        $this->assertSame('16', $values['Wind Speed']['value']);
        $this->assertSame('km/h', $values['Wind Speed']['unit']);
        $this->assertSame('E / 90', $values['Wind Degree']['value']);
        $this->assertSame('60', $values['Humidity']['value']);
        $this->assertSame('1013', $values['Pressure']['value']);
        $this->assertNull($weatherCache->getValue($context->activity()));
    }

    #[DataProvider('raceDistanceSettings')]
    public function testRaceResultUsesExplicitDistanceUnitsAndPrecision(string $unit, string $decimals, string $expected): void
    {
        $this->connection->executeStatement('INSERT INTO `' . $this->tablePrefix . 'raceresult` (`activity_id`, `accountid`, `official_distance`, `official_time`, `officially_measured`, `name`) VALUES (?, ?, ?, ?, ?, ?)', [self::TRAINING_ID, self::ACCOUNT_ID, 10.0, 1800, 1, 'Test race']);
        $translator = new FakeTranslator();
        $configuration = new RunalyzeConfigurationList($translator, [
            'general.DISTANCE_UNIT_SYSTEM' => $unit,
            'activity-view.TRAINING_DECIMALS' => $decimals,
        ]);

        $context = $this->presentationContext(self::TRAINING_ID, isShared: true, translator: $translator, configuration: $configuration);
        $data = new TrainingView($context, $translator)->templateData();

        foreach ($data['sections'] as $section) {
            foreach ($section['rows'] as $row) {
                foreach ($row['data']['plot']['tabs'] ?? [] as $tab) {
                    if ($tab['key'] === 'notes') {
                        $this->assertNotNull($tab['table']['race_result']);
                        $items = array_column($tab['table']['race_result']['items'], 'content', 'label');
                        $this->assertMatchesRegularExpression($expected, (string) $items['Official distance']);
                        $this->assertSame('30:00', $items['Official time']);
                        return;
                    }
                }
            }
        }

        $this->fail('The race result is missing from the notes tab.');
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function raceDistanceSettings(): iterable
    {
        yield 'imperial with two decimals' => ['imperial', '2', '/^6\\.21\x{A0}mi$/u'];
        yield 'metric with one decimal' => ['metric', '1', "/^10[,.]0\u{A0}km\$/"];
    }

    public function testTrainingViewUsesDeclarativePowerTemperatureRespirationAndHrvChartsWithDatabaseMeasurements(): void
    {
        $this->connection->executeStatement('INSERT INTO `' . $this->tablePrefix . 'trackdata` (`activityid`, `accountid`, `time`, `temperature`, `respiration_rate`, `power`) VALUES (?, ?, ?, ?, ?, ?)', [self::TRAINING_ID, self::ACCOUNT_ID, '0|600|1200|1800', '10|0||10', '12|12.5||20.5', '100|150||250']);
        $this->connection->executeStatement('INSERT INTO `' . $this->tablePrefix . 'hrv` (`activityid`, `accountid`, `data`) VALUES (?, ?, ?)', [self::TRAINING_ID, self::ACCOUNT_ID, '500|510|500|520|800']);

        $configuration = new RunalyzeConfigurationList(new FakeTranslator(), [
            'general.TEMPERATURE_UNIT' => TemperatureUnit::CELSIUS,
            'activity-view.TRAINING_PLOT_PRECISION' => '200points',
        ]);

        $data = $this->trainingViewFor(self::TRAINING_ID, configuration: $configuration)->templateData();
        $charts = $this->tabPlots($data['sections'], ['power', 'temperature', 'respirationrate', 'hrv', 'hrv-sd', 'hrvpoincare']);

        $this->assertCount(6, $charts);
        $this->assertSame('power_' . self::TRAINING_ID, $charts['power']['css_id']);
        $this->assertArrayNotHasKey('js', $charts['power']);
        $power = json_decode($charts['power']['chart']['specification'], true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(['Power', 'Time'], array_column($power['series'], 'name'));
        $this->assertSame([[600000, 150.0], [1200000, null], [1800000, 250.0]], $power['series'][0]['data']);
        $this->assertTrue($power['series'][1]['auxiliary']);
        $this->assertSame([[600000, 600.0], [1200000, 1200.0], [1800000, 1800.0]], $power['series'][1]['data']);
        $this->assertTrue($power['selection']);
        $this->assertArrayNotHasKey('route', $power);

        $this->assertSame('temperature_' . self::TRAINING_ID, $charts['temperature']['css_id']);
        $this->assertArrayNotHasKey('js', $charts['temperature']);
        $temperature = json_decode($charts['temperature']['chart']['specification'], true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame([[600000, 0.0], [1200000, null], [1800000, 10.0]], $temperature['series'][0]['data']);
        $this->assertTrue($temperature['selection']);
        $this->assertArrayNotHasKey('route', $temperature);

        $this->assertSame('respirationrate_' . self::TRAINING_ID, $charts['respirationrate']['css_id']);
        $this->assertArrayNotHasKey('js', $charts['respirationrate']);
        $respiration = json_decode($charts['respirationrate']['chart']['specification'], true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame([[600000, 12.5], [1200000, null], [1800000, 20.5]], $respiration['series'][0]['data']);
        $this->assertEqualsWithDelta(16.5, $respiration['series'][0]['markings'][0]['from'], PHP_FLOAT_EPSILON);
        $this->assertTrue($respiration['selection']);
        $this->assertArrayNotHasKey('route', $respiration);

        $this->assertSame('hrvpoincare_' . self::TRAINING_ID, $charts['hrvpoincare']['css_id']);
        $this->assertArrayNotHasKey('js', $charts['hrvpoincare']);
        $poincare = json_decode($charts['hrvpoincare']['chart']['specification'], true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame([[500.0, 510.0], [510.0, 500.0], [500.0, 520.0]], $poincare['series'][0]['data']);
        $this->assertArrayNotHasKey('selection', $poincare);
        $this->assertArrayNotHasKey('route', $poincare);

        $this->assertArrayNotHasKey('js', $charts['hrv']);
        $intervals = json_decode($charts['hrv']['chart']['specification'], true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame([[0, 500.0], [1, 510.0], [2, 500.0], [3, 520.0], [4, 800.0]], $intervals['series'][0]['data']);
        $this->assertFalse($intervals['xAxis']['show']);
        $this->assertArrayNotHasKey('selection', $intervals);

        $this->assertArrayNotHasKey('js', $charts['hrv-sd']);
        $differences = json_decode($charts['hrv-sd']['chart']['specification'], true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame([[1, 10.0], [2, -10.0], [3, 20.0], [4, 280.0]], $differences['series'][0]['data']);
        $this->assertArrayNotHasKey('selection', $differences);
    }

    public function testTemperatureChartsUseTheExplicitAccountSettings(): void
    {
        $this->connection->executeStatement('INSERT INTO `' . $this->tablePrefix . 'trackdata` (`activityid`, `accountid`, `time`, `distance`, `temperature`) VALUES (?, ?, ?, ?, ?)', [self::TRAINING_ID, self::ACCOUNT_ID, '0|600|1200|1800', '0|1|2|3', '10|0||10']);
        $translator = new FakeTranslator();
        $owner = new RunalyzeConfigurationList($translator, [
            'general.TEMPERATURE_UNIT' => TemperatureUnit::FAHRENHEIT,
            'activity-view.TRAINING_PLOT_SMOOTH' => 'true',
            'activity-view.TRAINING_PLOT_XAXIS_TIME' => 'true',
        ]);
        $viewer = new RunalyzeConfigurationList($translator, [
            'general.TEMPERATURE_UNIT' => TemperatureUnit::CELSIUS,
            'activity-view.TRAINING_PLOT_SMOOTH' => 'false',
            'activity-view.TRAINING_PLOT_XAXIS_TIME' => 'false',
        ]);

        $ownerChart = $this->activityChartFor($owner, 'temperature');
        $viewerChart = $this->activityChartFor($viewer, 'temperature');

        $this->assertSame([[600000, 32.0], [1200000, null], [1800000, 50.0]], $ownerChart['series'][0]['data']);
        $this->assertTrue($ownerChart['series'][0]['smooth']);
        $this->assertSame([[1, 0.0], [2, null], [3, 10.0]], $viewerChart['series'][0]['data']);
        $this->assertFalse($viewerChart['series'][0]['smooth']);
        $this->assertSame($ownerChart, $this->activityChartFor($owner, 'temperature'));
    }

    public function testRespirationChartUsesExplicitAccountSettings(): void
    {
        $this->connection->executeStatement('INSERT INTO `' . $this->tablePrefix . 'trackdata` (`activityid`, `accountid`, `time`, `distance`, `respiration_rate`) VALUES (?, ?, ?, ?, ?)', [self::TRAINING_ID, self::ACCOUNT_ID, '0|600|1200|1800', '0|1|2|3', '12|12.5||20.5']);
        $this->connection->executeStatement('INSERT INTO `' . $this->tablePrefix . 'hrv` (`activityid`, `accountid`, `data`) VALUES (?, ?, ?)', [self::TRAINING_ID, self::ACCOUNT_ID, '500|510|500|520|800']);

        $translator = new FakeTranslator();
        $owner = new RunalyzeConfigurationList($translator, [
            'general.DISTANCE_UNIT_SYSTEM' => 'metric',
            'activity-view.TRAINING_PLOT_PRECISION' => '200points',
            'activity-view.TRAINING_PLOT_SMOOTH' => 'true',
            'activity-view.TRAINING_PLOT_XAXIS_TIME' => 'true',
        ]);
        $viewer = new RunalyzeConfigurationList($translator, [
            'general.DISTANCE_UNIT_SYSTEM' => 'imperial',
            'activity-view.TRAINING_PLOT_PRECISION' => '200points',
            'activity-view.TRAINING_PLOT_SMOOTH' => 'false',
            'activity-view.TRAINING_PLOT_XAXIS_TIME' => 'false',
        ]);

        $ownerChart = $this->activityChartFor($owner, 'respirationrate');
        $viewerChart = $this->activityChartFor($viewer, 'respirationrate');

        $this->assertSame([[600000, 12.5], [1200000, null], [1800000, 20.5]], $ownerChart['series'][0]['data']);
        $this->assertTrue($ownerChart['series'][0]['smooth']);
        $this->assertSame([[1, 12.5], [2, null], [3, 20.5]], $viewerChart['series'][0]['data']);
        $this->assertSame('mi', $viewerChart['xAxis']['formatter']['unit']);
        $this->assertFalse($viewerChart['series'][0]['smooth']);
        $this->assertSame($ownerChart, $this->activityChartFor($owner, 'respirationrate'));
    }

    /**
     * @return array<string, mixed>
     */
    private function activityChartFor(RunalyzeConfigurationList $configuration, string $key): array
    {
        $translator = new FakeTranslator();
        $context = $this->presentationContext(self::TRAINING_ID, translator: $translator, configuration: $configuration);
        $data = new TrainingView($context, $translator)->templateData();

        foreach ($data['sections'] as $section) {
            foreach ($section['rows'] as $row) {
                foreach ($row['data']['plot']['tabs'] ?? [] as $tab) {
                    if ($tab['key'] === $key) {
                        return json_decode($tab['plot']['chart']['specification'], true, flags: JSON_THROW_ON_ERROR);
                    }
                }
            }
        }

        $this->fail('Activity chart not found: ' . $key);
    }

    public function testTrainingViewUsesDeclarativeRunningDynamicsCharts(): void
    {
        $this->connection->executeStatement('UPDATE `' . $this->tablePrefix . 'training` SET `distance` = ?, `cadence` = ?, `stride_length` = ?, `vertical_oscillation` = ?, `vertical_ratio` = ?, `groundcontact` = ?, `groundcontact_balance` = ? WHERE `id` = ?', [5.1, 85, 100, 90, 80, 250, 5030, self::TRAINING_ID]);
        $this->connection->executeStatement('INSERT INTO `' . $this->tablePrefix . 'trackdata` (`activityid`, `accountid`, `time`, `distance`, `cadence`, `vertical_oscillation`, `groundcontact`, `groundcontact_balance`) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [self::TRAINING_ID, self::ACCOUNT_ID, '0|600|1200|1800', '0|1.7|3.4|5.1', '85|85|85|85', '70|80||90', '200|240||300', '4900|5000|0|5100']);

        $configuration = new RunalyzeConfigurationList(new FakeTranslator(), [
            'general.RUNNINGSPORT' => (string) self::SPORT_ID,
            'activity-view.TRAINING_PLOT_PRECISION' => '200points',
            'activity-view.TRAINING_PLOT_XAXIS_TIME' => 'true',
        ]);

        $data = $this->trainingViewFor(self::TRAINING_ID, configuration: $configuration)->templateData();
        $expected = [
            'verticalratio' => [8.0, null, 9.0, 8.0, 'verticalRatio'],
            'verticaloscillation' => [8.0, null, 9.0, 9.0, 'verticaloscillation'],
            'groundcontact' => [240.0, null, 300.0, 250.0, 'groundcontact'],
            'groundcontact_balance' => [50.0, null, 51.0, 50.3, 'groundcontact_balance'],
        ];
        $charts = $this->tabPlots($data['sections'], array_keys($expected));

        $this->assertCount(4, $charts);
        foreach ($expected as $key => [$first, $gap, $last, $average, $plotKey]) {
            $this->assertSame($plotKey . '_' . self::TRAINING_ID, $charts[$key]['css_id']);
            $this->assertArrayNotHasKey('js', $charts[$key]);
            $spec = json_decode($charts[$key]['chart']['specification'], true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame([[600000, $first], [1200000, $gap], [1800000, $last]], $spec['series'][0]['data']);
            $this->assertSame('scatter', $spec['series'][0]['type']);
            $this->assertEqualsWithDelta($average, $spec['series'][0]['markings'][0]['from'], 0.000001);
            $this->assertTrue($spec['selection']);
        }
    }

    public function testTrainingViewUsesDeclarativeSensorChartsIncludingSecondSensorOnly(): void
    {
        $this->connection->executeStatement('INSERT INTO `' . $this->tablePrefix . 'trackdata` (`activityid`, `accountid`, `time`, `impact_gs_left`, `braking_gs_right`, `footstrike_type_right`, `pronation_excursion_left`, `performance_condition`, `thb_1`) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)', [self::TRAINING_ID, self::ACCOUNT_ID, '0|600|1200|1800', '5|6|0|8', '2|3||4', '5|6|0|12', '5|6|0|8', '0|-6|0|12', '1000|1250|0|1500']);

        $configuration = new RunalyzeConfigurationList(new FakeTranslator(), [
            'activity-view.TRAINING_PLOT_PRECISION' => '200points',
        ]);

        $data = $this->trainingViewFor(self::TRAINING_ID, configuration: $configuration)->templateData();
        $expected = [
            'impact_gs' => ['impact_gs', 'Impact Gs (left)', [[600000, 6.0], [1800000, 8.0]]],
            'braking_gs' => ['braking_gs', 'Braking Gs (right)', [[600000, 3.0], [1800000, 4.0]]],
            'footstrike_type' => ['footstrike_type', 'Footstrike (right)', [[600000, 6.0], [1800000, 12.0]]],
            'pronation_excursion' => ['pronation_excursion', 'Pronation excursion (left)', [[600000, 6.0], [1800000, 8.0]]],
            'performancecondition' => ['performancecondition', 'Performance condition', [[600000, -6.0], [1200000, 0.0], [1800000, 12.0]]],
            'smo2AndThb' => ['smo2andthb', 'THb (2)', [[600000, 12.5], [1800000, 15.0]]],
        ];
        $charts = $this->tabPlots($data['sections'], array_keys($expected));

        $this->assertCount(6, $charts);
        foreach ($expected as $key => [$plotKey, $name, $points]) {
            $this->assertSame($plotKey . '_' . self::TRAINING_ID, $charts[$key]['css_id']);
            $this->assertArrayNotHasKey('js', $charts[$key]);
            $spec = json_decode($charts[$key]['chart']['specification'], true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame([$name], array_column($spec['series'], 'name'));
            $this->assertSame($points, $spec['series'][0]['data']);
            $this->assertCount(1, $spec['yAxes']);
            $this->assertTrue($spec['selection']);
        }
    }

    public function testTrainingViewUsesDeclarativeSwimmingChartsWithCalculatedSwolf(): void
    {
        $this->connection->executeStatement('UPDATE `' . $this->tablePrefix . 'training` SET `distance` = ?, `s` = ?, `swolf` = ? WHERE `id` = ?', [0.1, 92, 49, self::TRAINING_ID]);
        $this->connection->executeStatement('INSERT INTO `' . $this->tablePrefix . 'trackdata` (`activityid`, `accountid`, `time`) VALUES (?, ?, ?)', [self::TRAINING_ID, self::ACCOUNT_ID, '20|42|66|92']);
        $this->connection->executeStatement('INSERT INTO `' . $this->tablePrefix . 'swimdata` (`activityid`, `accountid`, `stroke`, `stroketype`, `pool_length`) VALUES (?, ?, ?, ?, ?)', [self::TRAINING_ID, self::ACCOUNT_ID, '20|22|24|26', '2|2|2|2', 2500]);

        $configuration = new RunalyzeConfigurationList(new FakeTranslator(), [
            'activity-view.TRAINING_PLOT_PRECISION' => '200points',
            'activity-view.TRAINING_PLOT_MODE' => ActivityPlotMode::SEPERATED,
            'activity-view.TRAINING_PLOT_XAXIS_TIME' => 'true',
        ]);

        $data = $this->trainingViewFor(self::TRAINING_ID, configuration: $configuration)->templateData();
        $expected = [
            'stroke' => ['Stroke', [[42000, 21.0], [66000, 24.0], [92000, 26.0]], 24.0],
            'swolf' => ['Swolf', [[42000, 42.0], [66000, 48.0], [92000, 52.0]], 49.0],
            'swolfcycles' => ['Swolf', [[42000, 31.5], [66000, 36.0], [92000, 39.0]], 36.0],
        ];
        $charts = $this->tabPlots($data['sections'], array_keys($expected));

        $this->assertCount(3, $charts);
        foreach ($expected as $key => [$name, $points, $average]) {
            $this->assertSame($key . '_' . self::TRAINING_ID, $charts[$key]['css_id']);
            $this->assertArrayNotHasKey('js', $charts[$key]);
            $spec = json_decode($charts[$key]['chart']['specification'], true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame([$name], array_column($spec['series'], 'name'));
            $this->assertSame($points, $spec['series'][0]['data']);
            $this->assertEqualsWithDelta($average, $spec['series'][0]['markings'][0]['from'], PHP_FLOAT_EPSILON);
            $this->assertSame('scatter', $spec['series'][0]['type']);
            $this->assertTrue($spec['selection']);
        }
    }

    /**
     * @param list<list<string>> $rows
     */
    #[TestWith(['metric', InternalSport::Running, [['First half', '5:33', '140', '1,29'], ['Second half', '5:33', '150', '1,20']]])]
    #[TestWith(['imperial', InternalSport::Running, [['First half', '5:33', '140', '4,22'], ['Second half', '5:33', '150', '3,94']]])]
    #[TestWith(['metric', InternalSport::Cycling, [['First half', '200', '140', '1,43'], ['Second half', '200', '150', '1,33']]])]
    public function testLongSteadyActivityShowsTheDecoupling(string $unit, InternalSport $sport, array $rows): void
    {
        $this->storeSteadyHour($sport, isPowerCalculated: false);

        $section = $this->decouplingSection(new RunalyzeConfigurationList(new FakeTranslator(), [
            'general.DISTANCE_UNIT_SYSTEM' => $unit,
        ]));

        $this->assertSame('glossary/aerobic-decoupling', $section['help_url'] ?? null);
        $data = $section['rows'][0]['data'];
        $this->assertSame('6,7', $data['info']['boxed_values'][0]['value']);
        $this->assertSame($rows, array_map(static fn (array $row): array => array_column($row['cells'], 'content'), $data['info']['table']['bodies'][0]['rows']));

        $chart = json_decode((string) $data['plot']['plot']['chart']['specification'], true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(['Aerobic decoupling', 'Heart rate', 'Average', "5\u{A0}%"], array_column($chart['series'], 'name'));
        $this->assertSame([6.7, 7.1], [$chart['series'][0]['data'][59][1], $chart['series'][1]['data'][59][1]]);
        $this->assertEquals([[0, 0], [1800000, 0], [1800000, null], [1800000, 6.7], [3600000, 6.7]], $chart['series'][2]['data']);
        $this->assertEquals([[0, 5], [3600000, 5]], $chart['series'][3]['data']);
    }

    public function testEstimatedPowerShowsNoDecoupling(): void
    {
        $this->storeSteadyHour(InternalSport::Cycling, isPowerCalculated: true);

        $this->assertNull($this->decouplingSection());
    }

    /**
     * @return array<string, mixed>|null
     */
    private function decouplingSection(?RunalyzeConfigurationList $configuration = null): ?array
    {
        return array_find(
            $this->trainingViewFor(self::TRAINING_ID, configuration: $configuration)->templateData()['sections'],
            static fn (array $section): bool => $section['header'] === 'Aerobic decoupling'
        );
    }

    private function storeSteadyHour(InternalSport $sport, bool $isPowerCalculated): void
    {
        $this->connection->update($this->tablePrefix . 'sport', [
            'internal_sport_id' => $sport->value,
            'speed' => PaceUnit::SecondsPerKilometer->value,
        ], [
            'id' => self::SPORT_ID,
        ]);
        $this->connection->update($this->tablePrefix . 'training', [
            'is_power_calculated' => (int) $isPowerCalculated,
        ], [
            'id' => self::TRAINING_ID,
        ]);
        $this->connection->insert($this->tablePrefix . 'trackdata', [
            'activityid' => self::TRAINING_ID,
            'accountid' => self::ACCOUNT_ID,
            'time' => implode('|', range(10, 3600, 10)),
            'distance' => implode('|', array_map(static fn (int $point): float => $point * 0.03, range(1, 360))),
            'power' => implode('|', array_fill(0, 360, 200)),
            'heartrate' => implode('|', [...array_fill(0, 180, 140), ...array_fill(0, 180, 150)]),
        ]);
    }

    public function testManualAndComputedLapsAreComparedWithGoalAndAverage(): void
    {
        $this->connection->executeStatement('UPDATE `' . $this->tablePrefix . 'sport` SET `speed` = ? WHERE `id` = ?', [PaceUnit::SecondsPerKilometer->value, self::SPORT_ID]);
        $this->connection->executeStatement('UPDATE `' . $this->tablePrefix . 'training` SET `distance` = ?, `s` = ?, `splits` = ?, `title` = ? WHERE `id` = ?', [2, 620, '1|5:00-1|5:20', 'Run in 5:00', self::TRAINING_ID]);
        $this->connection->executeStatement('INSERT INTO `' . $this->tablePrefix . 'trackdata` (`activityid`, `accountid`, `time`, `distance`) VALUES (?, ?, ?, ?)', [self::TRAINING_ID, self::ACCOUNT_ID, '0|300|620', '0|1|2']);

        $sections = array_column($this->trainingViewFor(self::TRAINING_ID)->templateData()['sections'], null, 'container_id');
        $laps = $sections['training-view-tabbed-laps'];

        $this->assertSame([
            'target' => 'training-view-tabbed-laps',
            'titles' => ['Manual Laps', 'Computed Laps'],
            'show_all' => false,
        ], $laps['change_menu']);

        $rows = array_column($laps['rows'], 'data');
        $this->assertSame([null, null], array_column(array_column($rows, 'plot'), 'plot'));
        $this->assertSame(
            [[0, -67], [32, -32]],
            array_map(
                static fn (array $row): array => array_map(static fn (array $lap): ?int => array_last($lap['cells'])['deviation'], $row['info']['table']['bodies'][0]['rows']),
                $rows
            )
        );
    }

    public function testTrainingViewUsesDeclarativeHeartRateChartWithDatabaseMeasurements(): void
    {
        $this->connection->executeStatement('UPDATE `' . $this->tablePrefix . 'training` SET `pulse_avg` = ?, `pulse_max` = ? WHERE `id` = ?', [135, 170, self::TRAINING_ID]);
        $this->connection->executeStatement('INSERT INTO `' . $this->tablePrefix . 'trackdata` (`activityid`, `accountid`, `time`, `heartrate`) VALUES (?, ?, ?, ?)', [self::TRAINING_ID, self::ACCOUNT_ID, '0|600|1200|1800', '100|120|0|170']);

        $configuration = new RunalyzeConfigurationList(new FakeTranslator(), [
            'general.HEART_RATE_UNIT' => HeartRateUnit::BPM,
            'activity-view.TRAINING_PLOT_PRECISION' => '200points',
            'activity-view.TRAINING_PLOT_MODE' => ActivityPlotMode::SEPERATED,
        ]);

        $data = $this->trainingViewFor(self::TRAINING_ID, configuration: $configuration)->templateData();
        foreach ($data['sections'] as $section) {
            foreach ($section['rows'] as $row) {
                foreach ($row['data']['plot']['tabs'] ?? [] as $tab) {
                    if (($tab['plot']['css_id'] ?? null) === 'heartrate_' . self::TRAINING_ID) {
                        $this->assertArrayNotHasKey('js', $tab['plot']);
                        $spec = json_decode($tab['plot']['chart']['specification'], true, flags: JSON_THROW_ON_ERROR);
                        $this->assertSame([[600000, 120.0], [1200000, 120.0], [1800000, 170.0]], $spec['series'][0]['data']);
                        $this->assertSame('bpm', $spec['yAxes'][0]['formatter']['unit']);
                        $this->assertSame('avg: 135 bpm', $spec['series'][0]['annotations'][0]['text']);
                        $this->assertTrue($spec['selection']);

                        return;
                    }
                }
            }
        }

        $this->fail('The declarative heart rate chart is missing.');
    }

    #[DataProvider('pacePlotModes')]
    public function testTrainingViewUsesDeclarativePaceChartWithDatabaseMeasurements(string $plotMode, string $plotKey, int $paceIndex): void
    {
        $this->connection->executeStatement('UPDATE `' . $this->tablePrefix . 'sport` SET `speed` = ? WHERE `id` = ?', [PaceUnit::SecondsPerKilometer->value, self::SPORT_ID]);
        $this->connection->executeStatement('UPDATE `' . $this->tablePrefix . 'training` SET `distance` = ?, `pulse_avg` = ?, `pulse_max` = ? WHERE `id` = ?', [6, 135, 170, self::TRAINING_ID]);
        $this->connection->executeStatement('INSERT INTO `' . $this->tablePrefix . 'trackdata` (`activityid`, `accountid`, `time`, `distance`, `heartrate`) VALUES (?, ?, ?, ?, ?)', [self::TRAINING_ID, self::ACCOUNT_ID, '0|600|1200|1800', '0|2|4|6', '100|120|0|170']);

        $configuration = new RunalyzeConfigurationList(new FakeTranslator(), [
            'activity-view.TRAINING_PLOT_PRECISION' => '200points',
            'activity-view.TRAINING_PLOT_MODE' => $plotMode,
            'general.HEART_RATE_UNIT' => HeartRateUnit::BPM,
            'activity-view.PACE_Y_AXIS_TYPE' => PaceAxisType::AS_SPEED,
            'activity-view.PACE_Y_LIMIT_MIN' => '240',
            'activity-view.PACE_Y_LIMIT_MAX' => '480',
            'activity-view.TRAINING_PLOT_XAXIS_TIME' => 'true',
        ]);

        $data = $this->trainingViewFor(self::TRAINING_ID, configuration: $configuration)->templateData();
        foreach ($data['sections'] as $section) {
            foreach ($section['rows'] as $row) {
                foreach ($row['data']['plot']['tabs'] ?? [] as $tab) {
                    if (($tab['plot']['css_id'] ?? null) === $plotKey . '_' . self::TRAINING_ID) {
                        $this->assertArrayNotHasKey('js', $tab['plot']);
                        $spec = json_decode($tab['plot']['chart']['specification'], true, flags: JSON_THROW_ON_ERROR);
                        $this->assertSame([[600000, 300000.0], [1200000, 300000.0], [1800000, 300000.0]], $spec['series'][$paceIndex]['data']);
                        $this->assertSame('reciprocal', $spec['yAxes'][$paceIndex]['transform']);
                        $this->assertSame(240000, $spec['yAxes'][$paceIndex]['min']);
                        $this->assertSame(480000, $spec['yAxes'][$paceIndex]['max']);
                        $this->assertSame([240000, 300000, 360000, 480000], $spec['yAxes'][$paceIndex]['ticks']);
                        if ($plotMode === ActivityPlotMode::SEPERATED) {
                            $this->assertSame('Moving average', $spec['series'][1]['name']);
                            $this->assertFalse($spec['series'][1]['visible']);
                        } else {
                            $heartRateIndex = 1 - $paceIndex;
                            $this->assertCount(2, $spec['series']);
                            $this->assertSame('Heartrate', $spec['series'][$heartRateIndex]['name']);
                            $this->assertSame([[600000, 120.0], [1200000, 120.0], [1800000, 170.0]], $spec['series'][$heartRateIndex]['data']);
                            $this->assertSame('bpm', $spec['yAxes'][$heartRateIndex]['formatter']['unit']);
                            $this->assertSame($paceIndex, $spec['series'][$paceIndex]['axis']);
                            $this->assertSame($heartRateIndex, $spec['series'][$heartRateIndex]['axis']);
                        }
                        $this->assertTrue($spec['selection']);

                        return;
                    }
                }
            }
        }

        $this->fail('The declarative pace chart is missing.');
    }

    /**
     * @return iterable<string, array{string, string, int}>
     */
    public static function pacePlotModes(): iterable
    {
        yield 'separated' => [ActivityPlotMode::SEPERATED, 'pace', 0];
        yield 'pace and heart rate' => [ActivityPlotMode::PACE_HR, 'pacehr', 0];
        yield 'collection without terrain' => [ActivityPlotMode::PACE_HR_ELEVATION, 'pacehrelevation', 1];
    }

    public function testFitDetailsShowTheTrainingBenefitAsColoredText(): void
    {
        $this->connection->update($this->tablePrefix . 'training', [
            'fit_training_effect_benefit' => TrainingBenefit::Threshold->value,
        ], [
            'id' => self::TRAINING_ID,
        ]);

        $page = $this->renderedSections(new RunalyzeConfigurationList(new FakeTranslator(), []), false);

        $this->assertSame('color:var(--color-warning);', $page->filter('dd span:contains("Threshold")')->attr('style'));
        $this->assertStringNotContainsString('<span', $page->filter('dl')->last()->text());
    }

    #[DataProvider('fitThresholds')]
    public function testFitDetailsDisplayTheLactateThreshold(int $unit, ?int $heartRate, ?float $speed, string $expected): void
    {
        $this->connection->update($this->tablePrefix . 'sport', [
            'speed' => $unit,
        ], [
            'id' => self::SPORT_ID,
        ]);
        $this->connection->update($this->tablePrefix . 'training', [
            'fit_lactate_threshold_hr' => $heartRate,
            'fit_lactate_threshold_pace_ms' => $speed,
        ], [
            'id' => self::TRAINING_ID,
        ]);

        $data = $this->trainingViewFor(self::TRAINING_ID)->templateData();
        foreach ($data['sections'] as $section) {
            foreach ($section['rows'] as $row) {
                foreach ($row['data']['plot']['tabs'] ?? [] as $tab) {
                    if ($tab['key'] === 'fitdetails') {
                        $values = array_column($tab['table']['rows'], 'value', 'desc');
                        $this->assertSame($expected, $values['New lactate threshold (bpm | pace):']);
                        $this->assertSame('lactate-threshold', array_column($tab['table']['rows'], 'glossary', 'desc')['New lactate threshold (bpm | pace):']);
                        return;
                    }
                }
            }
        }

        $this->fail('The FIT details tab is missing.');
    }

    /**
     * @return iterable<string, array{int, int|null, float|null, string}>
     */
    public static function fitThresholds(): iterable
    {
        yield 'running pace' => [PaceUnit::SecondsPerKilometer->value, 165, 3.22, "165 | 5:11\u{A0}min/km"];
        yield 'speed without heart rate' => [PaceUnit::KilometerPerHour->value, null, 3.22, "- | 11,6\u{A0}km/h"];
        yield 'heart rate without speed' => [PaceUnit::SecondsPerKilometer->value, 165, null, '165 | -'];
        yield 'missing values' => [PaceUnit::SecondsPerKilometer->value, null, null, '-'];
        yield 'zero speed' => [PaceUnit::SecondsPerKilometer->value, 165, 0.0, '165 | -'];
    }

    /**
     * @param array<string, mixed> $data
     */
    private function assertThatTheOverviewAndSectionsAreProvided(array $data): void
    {
        $this->assertNotEmpty($data['overview']);
        $this->assertNotEmpty($data['sections']);

        $tabbedPlotRows = 0;
        $rowsWithBoxedValues = 0;

        foreach ($data['sections'] as $section) {
            $this->assertArrayHasKey('header', $section);
            $this->assertNotEmpty($section['rows']);

            foreach ($section['rows'] as $row) {
                if (($row['data']['plot']['kind'] ?? '') === 'tabbed_plot') {
                    ++$tabbedPlotRows;

                    foreach ($row['data']['plot']['tabs'] as $tab) {
                        $this->assertArrayHasKey('key', $tab);
                        $this->assertArrayHasKey('table', $tab);
                        $this->assertArrayHasKey('plot', $tab);

                        if (isset($tab['plot'])) {
                            $this->assertArrayHasKey('css_id', $tab['plot']);
                            $this->assertArrayHasKey('chart', $tab['plot']);
                            $this->assertArrayNotHasKey('js', $tab['plot']);
                        }

                        if (isset($tab['table']) && ! isset($tab['table']['template'])) {
                            $this->assertArrayHasKey('header', $tab['table']);
                            $this->assertTrue(isset($tab['table']['rows']) || isset($tab['table']['bodies']));
                        }
                    }
                }

                if (($row['data']['plot']['kind'] ?? '') === 'plot' && isset($row['data']['plot']['plot'])) {
                    $this->assertArrayHasKey('chart', $row['data']['plot']['plot']);
                    $this->assertArrayNotHasKey('js', $row['data']['plot']['plot']);
                }

                if (($row['data']['kind'] ?? '') === 'row') {
                    $this->assertArrayHasKey('table', $row['data']['info']);

                    if (isset($row['data']['info']['table'])) {
                        $this->assertArrayHasKey('header', $row['data']['info']['table']);
                        $this->assertTrue(isset($row['data']['info']['table']['rows']) || isset($row['data']['info']['table']['bodies']));
                    }

                    if (($row['data']['info']['boxed_values'] ?? []) !== []) {
                        ++$rowsWithBoxedValues;
                    }
                }
            }
        }

        $this->assertGreaterThan(0, $tabbedPlotRows, 'At least one tabbed plot row must be part of the sections.');
        $this->assertGreaterThan(0, $rowsWithBoxedValues, 'At least one row with boxed values must be part of the sections.');
    }

    /**
     * @param array<int, mixed[]> $sections
     * @param list<string> $keys
     * @return array<string, mixed[]>
     */
    private function tabPlots(array $sections, array $keys): array
    {
        $plots = [];

        foreach ($sections as $section) {
            foreach ($section['rows'] as $row) {
                foreach ($row['data']['plot']['tabs'] ?? [] as $tab) {
                    if (in_array($tab['key'], $keys, true)) {
                        $plots[$tab['key']] = $tab['plot'];
                    }
                }
            }
        }

        return $plots;
    }

    private function presentationContext(
        int $trainingId,
        bool $isShared = false,
        ?TranslatorInterface $translator = null,
        ?RunalyzeConfigurationList $configuration = null
    ): ActivityPresentationContext {
        $translator ??= new FakeTranslator();
        $configuration ??= new RunalyzeConfigurationList($translator);

        return new ActivityPresentationContext(
            $trainingId,
            self::ACCOUNT_ID,
            $translator,
            new DbalActivityPresentationDataProvider($this->connection, self::ACCOUNT_ID, $this->tablePrefix, $translator, $configuration),
            new AccountActivityViewSettings($configuration),
            new DateTimeZone('UTC'),
            $isShared
        );
    }

    private function trainingViewFor(int $trainingId, bool $isShared = false, ?RunalyzeConfigurationList $configuration = null): TrainingView
    {
        $translator = new FakeTranslator();

        return new TrainingView(
            $this->presentationContext($trainingId, $isShared, $translator, $configuration),
            $translator,
            nextActivityId: $isShared ? null : self::NEXT_TRAINING_ID
        );
    }

    private function insertAccount(): void
    {
        $this->connection->insert($this->tablePrefix . 'account', [
            'id' => self::ACCOUNT_ID,
            'username' => self::USERNAME,
            'mail' => self::USERNAME . '@example.test',
        ]);
    }

    private function insertSport(): void
    {
        $this->connection->insert($this->tablePrefix . 'sport', [
            'id' => self::SPORT_ID,
            'name' => 'Running',
            'accountid' => self::ACCOUNT_ID,
        ]);
    }

    private function insertTraining(int $id, string $localStartTime): void
    {
        $this->connection->insert($this->tablePrefix . 'training', [
            'id' => $id,
            'accountid' => self::ACCOUNT_ID,
            'sportid' => self::SPORT_ID,
            'time' => LocalTime::fromString($localStartTime)->getTimestamp(),
            's' => 1800,
            'distance' => 10,
            'kcal' => 300,
            'title' => 'My Test Activity',
        ]);
    }

    /**
     * @param array<string, int|float|string|null> $values
     */
    #[DataProvider('invalidStoredValues')]
    public function testTrainingViewSupportsIncompleteAndInvalidStoredValues(string $table, array $values): void
    {
        $this->storeCompleteActivity();
        $this->connection->update($this->tablePrefix . $table, $values, [
            'accountid' => self::ACCOUNT_ID,
        ]);

        $data = $this->trainingViewFor(self::TRAINING_ID)->templateData();

        $this->assertThatTheOverviewAndSectionsAreProvided($data);
        $this->assertStringNotContainsString('INF', json_encode($data, JSON_THROW_ON_ERROR));
    }

    /**
     * @return iterable<string, array{string, array<string, int|float|string|null>}>
     */
    public static function invalidStoredValues(): iterable
    {
        yield 'complete race activity' => ['training', [
            'title' => 'My Test Activity',
        ]];
        yield 'no duration' => ['training', [
            's' => 0,
        ]];
        yield 'laps without duration' => ['training', [
            'splits' => '1.000|0:00',
        ]];
        yield 'numbers instead of json objects' => ['training', [
            'splits_additional' => '-1',
            'pace_goal' => '0',
        ]];
        yield 'impossible weather and training effect' => ['training', [
            'humidity' => 255,
            'weather_source' => 255,
            'fit_training_effect' => 9.9,
        ]];
        yield 'no times' => ['trackdata', [
            'time' => null,
        ]];
        yield 'reversed times' => ['trackdata', [
            'time' => '1800|1200|600|0',
        ]];
        yield 'text instead of times' => ['trackdata', [
            'time' => 'abc',
        ]];
        yield 'huge distance' => ['trackdata', [
            'distance' => '0|1.7|99999999|5.1',
        ]];
        yield 'incomplete distances' => ['trackdata', [
            'distance' => '0|1.7',
        ]];
        yield 'huge measurements' => ['trackdata', [
            'heartrate' => '1e300|1e300|1e300|1e300',
            'cadence' => '1e300|1e300|1e300|1e300',
        ]];
        yield 'invalid pauses' => ['trackdata', [
            'pauses' => '[1,{"time":"x","duration":null}]',
        ]];
        yield 'invalid positions' => ['route', [
            'geohashes' => '!|!|!|!',
        ]];
        yield 'incomplete positions' => ['route', [
            'geohashes' => 'u0v90mey4wr9|u0v90rp9092c',
        ]];
        yield 'incomplete elevations' => ['route', [
            'elevations_original' => '100',
            'elevations_corrected' => null,
            'geohashes' => null,
        ]];
        yield 'short pool' => ['swimdata', [
            'pool_length' => 50,
        ]];
        yield 'unknown stroke types' => ['swimdata', [
            'stroketype' => '77|x||-1',
        ]];
        yield 'invalid intervals' => ['hrv', [
            'data' => '0|0|-5|x',
        ]];
    }

    private function storeCompleteActivity(): void
    {
        $this->connection->insert($this->tablePrefix . 'route', [
            'accountid' => self::ACCOUNT_ID,
            'name' => 'Test route',
            'cities' => '',
            'geohashes' => 'u0v90mey4wr9|u0v90rp9092c|u0v90xh7kdtg|u0v90mey4wr9',
            'elevations_original' => '100|110|120|100',
            'elevations_corrected' => '101|111|121|101',
        ]);
        $this->connection->update($this->tablePrefix . 'training', [
            'routeid' => $this->connection->lastInsertId(),
            'splits' => '1.000|6:00-R0.500|4:00-3.600|20:00',
        ], [
            'id' => self::TRAINING_ID,
        ]);
        $this->connection->update($this->tablePrefix . 'sport', [
            'internal_sport_id' => InternalSport::Running->value,
        ], [
            'id' => self::SPORT_ID,
        ]);
        $this->connection->insert($this->tablePrefix . 'trackdata', [
            'activityid' => self::TRAINING_ID,
            'accountid' => self::ACCOUNT_ID,
            'time' => '0|600|1200|1800',
            'distance' => '0|1.7|3.4|5.1',
            'heartrate' => '120|140|150|160',
            'cadence' => '85|86|87|88',
            'smo2_0' => '60|61|62|63',
            'pauses' => '[{"time":600,"duration":30}]',
        ]);
        $this->connection->insert($this->tablePrefix . 'swimdata', [
            'activityid' => self::TRAINING_ID,
            'accountid' => self::ACCOUNT_ID,
            'stroke' => '10|11|12|13',
            'stroketype' => '0|1|2|3',
            'pool_length' => 2500,
        ]);
        $this->connection->insert($this->tablePrefix . 'hrv', [
            'activityid' => self::TRAINING_ID,
            'accountid' => self::ACCOUNT_ID,
            'data' => '500|510|500|520',
        ]);
        $this->connection->insert($this->tablePrefix . 'raceresult', [
            'activity_id' => self::TRAINING_ID,
            'accountid' => self::ACCOUNT_ID,
            'official_distance' => 5.0,
            'official_time' => 1700,
            'officially_measured' => 1,
            'name' => 'Test race',
        ]);
    }

    #[TestWith([null, false])]
    #[TestWith([EnergySource::Device, false])]
    #[TestWith([EnergySource::Manual, false])]
    #[TestWith([EnergySource::Estimated, true])]
    public function testOnlyEstimatedEnergyIsMarked(?EnergySource $source, bool $isMarked): void
    {
        $this->storeCompleteActivity();
        $this->connection->update($this->tablePrefix . 'training', [
            'kcal' => 500,
            'kcal_source' => $source?->value,
            'pulse_avg' => 150,
        ], [
            'id' => self::TRAINING_ID,
        ]);

        $page = $this->renderedSections(new RunalyzeConfigurationList(new FakeTranslator(), []), false);

        $this->assertSame($isMarked, $page->filter('dd .fa-calculator[title="This value has been estimated."]')->count() > 0);
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\Component\Dataset;

use App\Component\Activity\ActivityDataview;
use App\Component\Activity\ActivityLinker;
use App\Component\Activity\ActivityTypeDetails;
use App\Component\Activity\Data\ActivityDetails;
use App\Component\Activity\EquipmentDetails;
use App\Component\Activity\Weather\WeatherCondition;
use App\Component\Activity\Weather\WeatherSource;
use App\Component\Configuration\Parameter\ActivityRoutePrivacy;
use App\Component\Configuration\Parameter\WeekStart;
use App\Component\Configuration\RunalyzeConfigurationList;
use App\Component\Dataset\Column\AbstractEquipment;
use App\Component\Dataset\Column\MainEquipment;
use App\Component\Dataset\Column\Pace;
use App\Component\Dataset\Column\RaceResult;
use App\Component\Dataset\Column\Route as RouteKey;
use App\Component\Dataset\DatasetConfiguration;
use App\Component\Dataset\DatasetContext;
use App\Component\Dataset\DatasetKey;
use App\Component\Dataset\DatasetMetadataProvider;
use App\Component\Dataset\DatasetTable;
use App\Component\Sport\InternalSport;
use App\Component\Sport\SportDetails;
use App\Tests\Component\Activity\RendersTemplatesTrait;
use App\Tests\Fake\FakeTranslator;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DomCrawler\Crawler;
use TypeError;

#[Group('default')]
final class DatasetContextTest extends TestCase
{
    use RendersTemplatesTrait;

    public function testThatAllStringMethodsWork(): void
    {
        $Context = $this->createContext([
            ActivityDetails::TIMESTAMP => mktime(12, 0, 0, 10, 30, 2015),
            ActivityDetails::TIME_IN_SECONDS => 3600,
            ActivityDetails::DISTANCE => 12.3,
            Pace::DURATION_SUM_WITH_DISTANCE_KEY => 42,
        ]);

        $translator = new FakeTranslator();
        $Configuration = DatasetConfiguration::fromRows([], $translator);

        foreach ($Configuration->allKeys() as $key) {
            $column = $key->column($translator);
            $this->assertStringNotContainsString('&lt;', $this->renderCell($column->contentFor($Context)), 'Escaped HTML for key ' . $key->name);
        }
    }

    public function testPerceivedExertionPreservesEmptyAndFormattedValues(): void
    {
        $key = DatasetKey::RPE->column(new FakeTranslator());
        $missing = $this->createContext([
            ActivityDetails::RPE => null,
        ]);
        $recorded = $this->createContext([
            ActivityDetails::RPE => 7,
        ]);

        $this->assertSame('', $this->renderCell($key->contentFor($missing)));
        $this->assertSame(7, $recorded->dataview()->rpe(true));
        $this->assertStringContainsString('class="rpe-icon"', $this->renderCell($key->contentFor($recorded)));
        $this->assertStringContainsString('>7</span>', $this->renderCell($key->exampleFor($recorded)));
    }

    public function testContextFromArrayWithoutSportAndType(): void
    {
        $Context = $this->createContext([
            ActivityDetails::TIMESTAMP => mktime(12, 0, 0, 10, 30, 2015),
            ActivityDetails::TIME_IN_SECONDS => 3600,
            ActivityDetails::DISTANCE => 12.3,
            'more-data' => 42,
        ]);

        $this->assertSame('30.10.2015', date('d.m.Y', $Context->activity()->timestamp()));
        $this->assertSame(3600, $Context->activity()->duration());
        $this->assertEqualsWithDelta(12.3, $Context->activity()->distance(), PHP_FLOAT_EPSILON);
        $this->assertEquals(42, $Context->data('more-data'));
        $this->assertFalse($Context->hasSport());
        $this->assertFalse($Context->hasType());
        $this->assertSame(ActivityDataview::class, $Context->dataview()::class);
        $this->assertSame('30.10.2015', $Context->dataview()->date());
        $this->assertSame(ActivityLinker::class, $Context->linker()::class);
        $this->assertSame('activity/' . $Context->activity()->id() . '/edit', $Context->linker()->editUrl());
    }

    public function testContextFromObject(): void
    {
        $Context = $this->createContext(new ActivityDetails([
            ActivityDetails::TIMESTAMP => mktime(12, 0, 0, 10, 30, 2015),
        ], new FakeTranslator()));

        $this->assertSame('30.10.2015', date('d.m.Y', $Context->activity()->timestamp()));
    }

    public function testUnknownData(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $Context = $this->createContext(new ActivityDetails([
            ActivityDetails::TIMESTAMP => mktime(12, 0, 0, 10, 30, 2015),
        ], new FakeTranslator()));

        $Context->data('non-existing-key');
    }

    public function testUnknownDataWithNull(): void
    {
        $Context = $this->createContext(new ActivityDetails([
            ActivityDetails::TIMESTAMP => mktime(12, 0, 0, 10, 30, 2015),
            'null-data' => null,
        ], new FakeTranslator()));

        $this->assertNull($Context->data('null-data', true));
    }

    public function testWrongConstructor(): void
    {
        $this->expectException(TypeError::class);
        // @phpstan-ignore argument.type (Intentionally invalid input to verify the constructor type contract.)
        new DatasetContext(0, new FakeTranslator(), $this->createStub(DatasetMetadataProvider::class));
    }

    public function testEmptyConstructorData(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->createContext([]);
    }

    public function testReplacingActivityRetainsAccountPresentationSettings(): void
    {
        $translator = new FakeTranslator();
        $configuration = new RunalyzeConfigurationList($translator, [
            'general.DISTANCE_UNIT_SYSTEM' => 'imperial',
            'activity-view.TRAINING_DECIMALS' => '2',
        ]);
        $context = $this->createContext([
            ActivityDetails::DISTANCE => 2.0,
        ], $configuration);

        $this->assertSame("1.24\u{A0}mi", $context->dataview()->distance());

        $context->setActivityData([
            ActivityDetails::DISTANCE => 4.0,
        ]);

        $this->assertSame("2.49\u{A0}mi", $context->dataview()->distance());
        $configuration->set('general.DISTANCE_UNIT_SYSTEM', 'metric');

        $this->assertStringEndsWith("\u{A0}km", $context->dataview()->distance());
        $this->assertEqualsWithDelta(4.0, $context->activity()->distance(), PHP_FLOAT_EPSILON);
    }

    public function testReplacingActivityRetainsAccountWeekStart(): void
    {
        $configuration = new RunalyzeConfigurationList(new FakeTranslator(), [
            'general.WEEK_START' => (string) WeekStart::SUNDAY,
        ]);
        $context = $this->createContext([
            ActivityDetails::TIMESTAMP => mktime(12, 0, 0, 1, 4, 2024),
        ], $configuration);

        $this->assertStringContainsString(
            '?start=' . gmmktime(0, 0, 0, 12, 31, 2023) . '&amp;end=' . gmmktime(23, 59, 59, 1, 6, 2024),
            $context->linker()->weekLink('Week')
        );

        $context->setActivityData([
            ActivityDetails::TIMESTAMP => mktime(12, 0, 0, 1, 11, 2024),
        ]);

        $this->assertStringContainsString(
            '?start=' . gmmktime(0, 0, 0, 1, 7, 2024) . '&amp;end=' . gmmktime(23, 59, 59, 1, 13, 2024),
            $context->linker()->weekLink('Week')
        );
    }

    public function testRaceResultExampleUsesAccountDistanceSettings(): void
    {
        $translator = new FakeTranslator();
        $configuration = new RunalyzeConfigurationList($translator, [
            'general.DISTANCE_UNIT_SYSTEM' => 'imperial',
            'activity-view.TRAINING_DECIMALS' => '2',
        ]);
        $context = $this->createContext([
            'id' => 1,
        ], $configuration);
        $key = new RaceResult($translator);

        $this->assertStringContainsString('6.21', $this->renderCell($key->exampleFor($context)));
        $this->assertStringContainsString('mi', $this->renderCell($key->exampleFor($context)));
        $configuration->set('general.DISTANCE_UNIT_SYSTEM', 'metric');
        $this->assertStringContainsString('km', $this->renderCell($key->exampleFor($context)));
    }

    public function testMainEquipmentLinksAreOnlyRenderedForPrivateDatasets(): void
    {
        $translator = new FakeTranslator();
        $metadata = $this->createStub(DatasetMetadataProvider::class);
        $metadata->method('equipment')->willReturn(new EquipmentDetails(name: 'Running shoes', typeId: 3));
        $sport = new SportDetails(mainEquipmentTypeId: 3);
        $data = [
            AbstractEquipment::CONCAT_EQUIPMENT_KEY => '12,12',
        ];
        $private = new DatasetContext($data, $translator, $metadata, summarySport: $sport);
        $shared = new DatasetContext($data, $translator, $metadata, summarySport: $sport, isShared: true);
        $key = new MainEquipment($translator);

        $this->assertSame(
            '<a href="search?get=true&amp;equipmentid=12">Running shoes</a>',
            $this->renderCell($key->contentFor($private))
        );
        $this->assertSame('Running shoes', $key->contentFor($shared));
    }

    public function testEmptyReplacementData(): void
    {
        $context = $this->createContext([
            ActivityDetails::DISTANCE => 2.0,
        ]);

        $this->expectException(InvalidArgumentException::class);
        $context->setActivityData([]);
    }

    public function testMissingSport(): void
    {
        $context = $this->createContext([
            ActivityDetails::DISTANCE => 2.0,
        ]);

        $this->expectException(LogicException::class);
        $context->sport();
    }

    public function testMissingType(): void
    {
        $context = $this->createContext([
            ActivityDetails::DISTANCE => 2.0,
        ]);

        $this->expectException(LogicException::class);
        $context->type();
    }

    public function testMetadataAndRunningStateAreUpdatedWhenActivityChanges(): void
    {
        $translator = new FakeTranslator();
        $sport = new SportDetails(internalSport: InternalSport::Running);
        $type = new ActivityTypeDetails();
        $metadata = $this->createStub(DatasetMetadataProvider::class);
        $metadata->method('sport')->willReturn($sport);
        $metadata->method('type')->willReturn($type);
        $context = new DatasetContext([
            ActivityDetails::SPORTID => 2,
            ActivityDetails::TYPEID => 3,
        ], $translator, $metadata);

        $this->assertSame($metadata, $context->metadata());
        $this->assertTrue($context->hasSport());
        $this->assertTrue($context->hasType());
        $this->assertTrue($context->isRunning());
        $this->assertSame($sport, $context->sport());
        $this->assertSame($type, $context->type());
        $context->setData('additional', 42);
        $this->assertTrue($context->hasData('additional'));
        $this->assertSame(42, $context->data('additional'));

        $context->setActivityData([
            ActivityDetails::DISTANCE => 2.0,
        ]);

        $this->assertFalse($context->hasSport());
        $this->assertFalse($context->hasType());
        $this->assertFalse($context->isRunning());
        $this->assertFalse($context->hasData('additional'));
    }

    public function testSettingNewActivityAfterConstructor(): void
    {
        $Context = $this->createContext(new ActivityDetails([
            ActivityDetails::TIMESTAMP => mktime(12, 0, 0, 10, 30, 2015),
        ], new FakeTranslator()));
        $Context->setActivityData([
            ActivityDetails::TIMESTAMP => mktime(12, 0, 0, 11, 11, 2015),
        ]);

        $this->assertSame('11.11.2015', date('d.m.Y', $Context->activity()->timestamp()));
    }

    #[DataProvider('routeNamePrivacy')]
    public function testRouteNamesFollowTheMapPrivacyInSharedLists(string $mapPrivacy, bool $isShared, string $expected): void
    {
        $translator = new FakeTranslator();
        $context = new DatasetContext([
            'id' => 1,
            RouteKey::ROUTE_NAME_KEY => 'Around the lake',
        ], $translator, $this->createStub(DatasetMetadataProvider::class), isShared: $isShared, configuration: new RunalyzeConfigurationList($translator, [
            'privacy.TRAINING_MAP_PUBLIC_MODE' => $mapPrivacy,
        ]));

        $this->assertSame($expected, new RouteKey($translator)->contentFor($context));
    }

    /**
     * @return iterable<string, array{string, bool, string}>
     */
    public static function routeNamePrivacy(): iterable
    {
        yield 'hidden map in shared list' => [ActivityRoutePrivacy::NEVER, true, ''];
        yield 'map of races only in shared list' => [ActivityRoutePrivacy::RACE, true, ''];
        yield 'visible map in shared list' => [ActivityRoutePrivacy::ALWAYS, true, 'Around the lake'];
        yield 'hidden map in own list' => [ActivityRoutePrivacy::NEVER, false, 'Around the lake'];
    }

    public function testDatasetWeatherCreditsAreDeduplicatedAndVisibleInSearchTable(): void
    {
        $translator = new FakeTranslator();
        $table = new DatasetTable(new DatasetConfiguration([
            DatasetKey::Temperature->value => [
                'active' => true,
                'style' => '',
                'privacy' => true,
            ],
        ]), $translator);
        $rows = [];
        foreach ([WeatherSource::OpenMeteo, WeatherSource::OpenWeatherMap, WeatherSource::OpenMeteo, WeatherSource::MeteostatNet] as $source) {
            $context = $this->createContext([
                ActivityDetails::TEMPERATURE => 12,
                ActivityDetails::WEATHER_SOURCE => $source->value,
            ]);
            $rows[] = [
                'activityId' => count($rows) + 1,
                'date' => '30.12.2026',
                'cells' => $table->cells($context),
            ];
        }

        $html = $this->renderTemplate('search/results_list.html.twig', [
            'results' => [
                'columns' => $table->columns(),
                'rows' => $rows,
                'weatherAttribution' => $table->weatherAttribution(),
            ],
        ]);
        $this->assertSame(1, substr_count($html, 'data-weather-attribution'));
        $page = new Crawler($html);
        $this->assertSame(['[1]', '[2]', '[1]', '[3]'], $page->filter('sup[data-weather-footnote]')->each(static fn (Crawler $note): string => $note->text()));
        $this->assertSame(['[1]', '[2]', '[3]'], $page->filter('[data-weather-attribution] sup')->each(static fn (Crawler $note): string => $note->text()));
        foreach (['https://openweathermap.org/', 'https://meteostat.net/', 'https://open-meteo.com/'] as $url) {
            $this->assertSame(1, substr_count($html, 'href="' . $url . '"'));
        }
        $this->assertStringContainsString('CC BY 4.0', $html);
        $this->assertStringContainsString('ODbL', $html);
    }

    #[TestWith([DatasetKey::Weather, 12])]
    #[TestWith([DatasetKey::Temperature, 12])]
    #[TestWith([DatasetKey::Temperature, 0])]
    #[TestWith([DatasetKey::Wind, 12])]
    #[TestWith([DatasetKey::Humidity, 12])]
    #[TestWith([DatasetKey::AirPressure, 12])]
    #[TestWith([DatasetKey::WindChill, 2])]
    #[TestWith([DatasetKey::HeatIndex, 32])]
    public function testEveryWeatherColumnCanShowAProviderFootnote(DatasetKey $key, int $temperature): void
    {
        $translator = new FakeTranslator();
        $metadata = $this->createStub(DatasetMetadataProvider::class);
        $metadata->method('sport')->willReturn(new SportDetails(isOutside: true));
        $context = new DatasetContext([
            ActivityDetails::SPORTID => 1,
            ActivityDetails::WEATHERID => WeatherCondition::Sunny->value,
            ActivityDetails::TEMPERATURE => $temperature,
            ActivityDetails::WINDSPEED => 15,
            ActivityDetails::WINDDEG => 90,
            ActivityDetails::HUMIDITY => 65,
            ActivityDetails::PRESSURE => 1013,
            ActivityDetails::DISTANCE => 10,
            ActivityDetails::TIME_IN_SECONDS => 1800,
            ActivityDetails::WEATHER_SOURCE => WeatherSource::OpenMeteo->value,
        ], $translator, $metadata);
        $table = new DatasetTable(DatasetConfiguration::fromRows([
            [
                'keyid' => $key->value,
                'active' => 1,
                'style' => '',
                'privacy' => 1,
            ],
        ], $translator), $translator);

        $cells = $table->cells($context);
        $this->assertCount(1, $cells);
        $this->assertStringContainsString('data-weather-footnote>[1]</sup>', $this->renderCell($cells[0]['content']));
        $this->assertStringContainsString('https://open-meteo.com/', (string) $table->weatherAttribution());
    }

    #[TestWith([false, false, false, 1])]
    #[TestWith([true, false, false, 0])]
    #[TestWith([false, true, false, 0])]
    #[TestWith([false, true, true, 2])]
    public function testOneFootnotePerActivityPrefersTheVisibleWeatherIcon(bool $hideWeather, bool $unknownCondition, bool $hideTemperature, int $expectedIndex): void
    {
        $translator = new FakeTranslator();
        $metadata = $this->createStub(DatasetMetadataProvider::class);
        $metadata->method('sport')->willReturn(new SportDetails(isOutside: true));
        $context = new DatasetContext([
            ActivityDetails::SPORTID => 1,
            ActivityDetails::WEATHERID => $unknownCondition ? WeatherCondition::Unknown->value : WeatherCondition::Sunny->value,
            ActivityDetails::TEMPERATURE => 12,
            ActivityDetails::WINDSPEED => 15,
            ActivityDetails::WINDDEG => 90,
            ActivityDetails::TIME_IN_SECONDS => 1800,
            ActivityDetails::WEATHER_SOURCE => WeatherSource::OpenMeteo->value,
        ], $translator, $metadata);
        $configuration = DatasetConfiguration::fromRows(array_map(static fn (DatasetKey $key): array => [
            'keyid' => $key->value,
            'active' => 1,
            'style' => '',
            'privacy' => 1,
        ], [DatasetKey::Temperature, DatasetKey::Weather, DatasetKey::Wind]), $translator);
        $table = new DatasetTable($configuration, $translator);
        $hidden = [];
        if ($hideWeather) {
            $hidden[] = DatasetKey::Weather;
        }
        if ($hideTemperature) {
            $hidden[] = DatasetKey::Temperature;
        }

        $cells = $table->cells($context, $hidden);
        foreach ($cells as $index => $cell) {
            $this->assertSame($index === $expectedIndex, str_contains($this->renderCell($cell['content']), 'data-weather-footnote'));
        }

        // Even when the marker is placed at the icon, the temperature contributes to the summary.
        $summary = $table->cells(new DatasetContext([
            ActivityDetails::SPORTID => 1,
            ActivityDetails::TEMPERATURE => 12,
        ], $translator, $metadata), isSummary: true);
        $this->assertSame(! $hideTemperature, str_contains($this->renderCell($summary[0]['content']), 'data-weather-footnote'));
        $this->assertStringContainsString('https://open-meteo.com/', (string) $table->weatherAttribution());
    }

    public function testDatasetWeatherCreditsRequireDisplayedWeatherAndKnownProvider(): void
    {
        $translator = new FakeTranslator();
        $temperature = [
            'keyid' => DatasetKey::Temperature->value,
            'active' => 1,
            'style' => '',
            'privacy' => 1,
        ];
        $table = new DatasetTable(DatasetConfiguration::fromRows([$temperature], $translator), $translator);
        foreach ([
            [
                ActivityDetails::WEATHER_SOURCE => WeatherSource::MeteostatNet->value,
            ],
            [
                ActivityDetails::TEMPERATURE => 12,
                ActivityDetails::WEATHER_SOURCE => 255,
            ],
            [
                ActivityDetails::TEMPERATURE => 12,
                ActivityDetails::WEATHER_SOURCE => null,
            ],
        ] as $data) {
            $table->cells($this->createContext($data));
        }
        $this->assertNull($table->weatherAttribution());

        $known = $this->createContext([
            ActivityDetails::TEMPERATURE => 12,
            ActivityDetails::WEATHER_SOURCE => WeatherSource::OpenMeteo->value,
        ]);
        $table->cells($known, [DatasetKey::Temperature]);
        $this->assertNull($table->weatherAttribution());
        $private = new DatasetTable(DatasetConfiguration::fromRows([
            array_replace($temperature, [
                'privacy' => 0,
            ]),
        ], $translator, isShared: true), $translator);
        $private->cells($known);
        $this->assertNull($private->weatherAttribution());
        $html = $this->renderTemplate('dataset/weather_attribution.html.twig', [
            'weatherAttribution' => $private->weatherAttribution(),
        ]);
        $this->assertSame('', trim($html));
    }

    public function testShortActivitiesContributingToTemperatureSummaryAreCredited(): void
    {
        $translator = new FakeTranslator();
        $context = $this->createContext([
            ActivityDetails::TEMPERATURE => 12,
            ActivityDetails::TIME_IN_SECONDS => 1800,
            ActivityDetails::WEATHER_SOURCE => WeatherSource::OpenMeteo->value,
        ]);
        $table = new DatasetTable(new DatasetConfiguration([
            DatasetKey::Temperature->value => [
                'active' => true,
                'style' => '',
                'privacy' => true,
            ],
        ]), $translator);
        $table->includeWeatherSummarySource($context);
        $this->assertNull($table->weatherAttribution());
        $table->cells($this->createContext([
            ActivityDetails::TEMPERATURE => 14,
            ActivityDetails::TIME_IN_SECONDS => 1800,
            ActivityDetails::WEATHER_SOURCE => WeatherSource::MeteostatNet->value,
        ]));
        $summary = $table->cells($this->createContext([
            ActivityDetails::TEMPERATURE => 13,
        ]), isSummary: true);
        $summaryHtml = implode('', array_map($this->renderCell(...), array_column($summary, 'content')));
        $this->assertStringContainsString('data-weather-footnote>[1,2]</sup>', $summaryHtml);
        $this->assertStringContainsString('https://open-meteo.com/', (string) $table->weatherAttribution());

        $weatherOnly = new DatasetTable(DatasetConfiguration::fromRows([
            [
                'keyid' => DatasetKey::Weather->value,
                'active' => 1,
                'style' => '',
                'privacy' => 1,
            ],
        ], $translator), $translator);
        $weatherOnly->includeWeatherSummarySource($context);
        $this->assertNull($weatherOnly->weatherAttribution());

        $empty = new DatasetTable(DatasetConfiguration::fromRows([], $translator), $translator);
        $empty->includeWeatherSummarySource($this->createContext([
            ActivityDetails::WEATHER_SOURCE => WeatherSource::OpenMeteo->value,
        ]));
        $empty->includeWeatherSummarySource($this->createContext([
            ActivityDetails::TEMPERATURE => 12,
            ActivityDetails::TIME_IN_SECONDS => 0,
            ActivityDetails::WEATHER_SOURCE => WeatherSource::OpenMeteo->value,
        ]));
        $empty->includeWeatherSummarySource($this->createContext([
            ActivityDetails::TEMPERATURE => 12,
            ActivityDetails::TIME_IN_SECONDS => 1800,
            ActivityDetails::WEATHER_SOURCE => 255,
        ]));
        $summary = $empty->cells($this->createContext([
            ActivityDetails::TEMPERATURE => 12,
        ]), isSummary: true);
        $summaryHtml = implode('', array_map($this->renderCell(...), array_column($summary, 'content')));
        $this->assertStringNotContainsString('data-weather-footnote', $summaryHtml);
        $this->assertNull($empty->weatherAttribution());
    }

    /**
     * @param array<string, mixed>|ActivityDetails $data
     */
    private function createContext(array|ActivityDetails $data, ?RunalyzeConfigurationList $configuration = null): DatasetContext
    {
        return new DatasetContext($data, new FakeTranslator(), $this->createStub(DatasetMetadataProvider::class), configuration: $configuration);
    }
}

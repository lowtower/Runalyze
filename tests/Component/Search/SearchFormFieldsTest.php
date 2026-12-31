<?php

declare(strict_types=1);

namespace App\Tests\Component\Search;

use App\Component\Configuration\RunalyzeConfigurationList;
use App\Component\Search\SearchFormFields;
use App\Tests\Fake\FakeTranslator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[Group('default')]
final class SearchFormFieldsTest extends TestCase
{
    /**
     * @param array<string, string> $expectedUnits
     */
    #[DataProvider('unitSystems')]
    public function testFieldsUseAccountSpecificUnits(string $system, string $temperature, string $energy, array $expectedUnits): void
    {
        $translator = new FakeTranslator();
        $configuration = new RunalyzeConfigurationList($translator, [
            'general.DISTANCE_UNIT_SYSTEM' => $system,
            'general.TEMPERATURE_UNIT' => $temperature,
            'general.ENERGY_UNIT' => $energy,
            'vo2max.VO2MAX_USE_CORRECTION_FOR_ELEVATION' => 'true',
        ]);

        $fields = new SearchFormFields($configuration, [
            'sport' => [],
            'type' => [],
            'equipment' => [],
            'tag' => [],
        ], [], $translator);

        $units = array_column(array_merge(...array_column($fields->sections(), 'fields')), 'unit', 'name');
        foreach ($expectedUnits as $name => $unit) {
            $this->assertSame($unit, $units[$name]);
        }

        $sortOptions = $fields->mainFields()[2]['byOptions'];
        $this->assertArrayHasKey('vo2max', $sortOptions);
        $this->assertArrayNotHasKey('vo2max_with_elevation', $sortOptions);
    }

    /**
     * @return iterable<string, array{string, string, string, array<string, string>}>
     */
    public static function unitSystems(): iterable
    {
        yield 'metric' => ['metric', '°C', 'kcal', [
            'distance' => 'km',
            'elevation' => 'm',
            'stride_length' => 'm',
            'temperature' => '°C',
            'kcal' => 'kcal',
            'wind_speed' => 'km/h',
        ]];
        yield 'imperial' => ['imperial', '°F', 'kJ', [
            'distance' => 'mi',
            'elevation' => 'ft',
            'stride_length' => 'ft',
            'temperature' => '°F',
            'kcal' => 'kJ',
            'wind_speed' => 'mph',
        ]];
    }

    public function testFieldsPreserveSelectionsAndLabels(): void
    {
        $translator = new FakeTranslator();
        $configuration = new RunalyzeConfigurationList($translator);
        $fields = new SearchFormFields($configuration, [
            'sport' => [
                1 => 'Running',
                2 => 'Cycling',
            ],
            'type' => [],
            'equipment' => [],
            'tag' => [],
        ], [
            'sportid' => ['2'],
            'date-from' => '01.06.2025',
            'date-to' => '30.06.2025',
            'search-sort-by' => 'time',
            'search-sort-order' => 'ASC',
        ], $translator)->mainFields();

        $this->assertSame('sportid', $fields[0]['name']);
        $this->assertSame([
            1 => 'Running',
            2 => 'Cycling',
        ], $fields[0]['options']);
        $this->assertSame(['2'], $fields[0]['selected']);
        $this->assertSame('Choose sport(s)', $fields[0]['placeholder']);
        $this->assertSame('01.06.2025', $fields[1]['from']);
        $this->assertSame('30.06.2025', $fields[1]['to']);
        $this->assertSame('Date', $fields[2]['byOptions']['time']);
        $this->assertSame('time', $fields[2]['bySelected']);
        $this->assertSame('ASC', $fields[2]['orderSelected']);
    }

    /**
     * @param array<string, mixed> $filters
     * @param list<string> $expandedSections
     */
    #[DataProvider('filtersOfSections')]
    public function testOnlySectionsWithUsedFiltersAreExpanded(array $filters, array $expandedSections): void
    {
        $sections = $this->formFor($filters)->sections();

        $this->assertSame($expandedSections, array_column(array_filter($sections, static fn (array $section): bool => $section['expanded']), 'id'));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, list<string>}>
     */
    public static function filtersOfSections(): iterable
    {
        yield 'no filters' => [[], []];
        yield 'empty values of a submitted form' => [[
            'distance' => '',
            'is_race' => '',
            's' => '',
        ], []];
        yield 'number' => [[
            'distance' => '10',
        ], ['search-activity']];
        yield 'answer no' => [[
            'is_track' => '0',
        ], ['search-route']];
        yield 'multiple topics' => [[
            'weatherid' => ['2'],
            'pulse_avg' => '150',
        ], ['search-load', 'search-weather']];
    }

    /**
     * @param array<string, string> $filters
     */
    #[TestWith([[], '20'])]
    #[TestWith([[
        'resultsPerPage' => '100',
    ], '100'])]
    public function testResultsPerPageKeepTheSubmittedValue(array $filters, string $selected): void
    {
        $this->assertSame($selected, $this->formFor($filters)->outputFields()[0]['selected']);
    }

    /**
     * @param array<string, mixed> $filters
     */
    private function formFor(array $filters): SearchFormFields
    {
        $translator = new FakeTranslator();

        return new SearchFormFields(new RunalyzeConfigurationList($translator), [
            'sport' => [],
            'type' => [],
            'equipment' => [],
            'tag' => [],
        ], $filters, $translator);
    }
}

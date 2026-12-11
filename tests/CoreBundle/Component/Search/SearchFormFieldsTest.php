<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Search;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Bundle\CoreBundle\Component\Search\SearchFormFields;
use Runalyze\Tests\Fake\FakeTranslator;
use Runalyze\Translation\TranslatorRegistry;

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
        ], [], $translator)->fields();

        $units = array_column($fields, 'unit', 'name');
        foreach ($expectedUnits as $name => $unit) {
            $this->assertSame($unit, $units[$name]);
        }

        $this->assertArrayHasKey('vo2max', $fields[2]['byOptions']);
        $this->assertArrayNotHasKey('vo2max_with_elevation', $fields[2]['byOptions']);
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

    public function testFieldsPreserveSelectionsAndLabelsWithoutRegistry(): void
    {
        $translator = new FakeTranslator();
        $configuration = new RunalyzeConfigurationList($translator);
        $property = new ReflectionProperty(TranslatorRegistry::class, 'translator');
        $originalTranslator = $property->getValue();
        $property->setValue(null, null);

        try {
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
            ], $translator)->fields();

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
            $this->assertSame('Search', array_last($fields)['value']);
            $this->assertFalse(TranslatorRegistry::has());
        } finally {
            $property->setValue(null, $originalTranslator);
        }
    }
}

<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Search;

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

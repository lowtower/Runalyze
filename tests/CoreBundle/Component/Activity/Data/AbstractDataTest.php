<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Data;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\AbstractData;

class DataDouble extends AbstractData
{
    /**
     * @param array<string, mixed> $data
     */
    public function __construct(array $data = [], bool $checkArraySizes = false)
    {
        $this->checkArraySizes = $checkArraySizes;

        parent::__construct($data);
    }

    /**
     * @return list<string>
     */
    public function properties(): array
    {
        return ['scalar', 'arr', 'arr2', 'nullable', 'readonly'];
    }

    public function isArray(string $key): bool
    {
        return $key === 'arr' || $key === 'arr2';
    }

    protected function canBeNull(string $key): bool
    {
        return $key === 'nullable';
    }

    protected function canSet(string $key): bool
    {
        return $key !== 'readonly';
    }
}

final class IgnoringScalarDataDouble extends DataDouble
{
    protected function ignoreNonEmptyValue(string $key): bool
    {
        return $key === 'scalar';
    }
}

#[Group('default')]
final class AbstractDataTest extends TestCase
{
    public function testEmptyConstructorAppliesDefaultsForEachPropertyType(): void
    {
        $entity = new DataDouble();

        $this->assertSame('', $entity->get('scalar'));
        $this->assertSame([], $entity->get('arr'));
        $this->assertSame([], $entity->get('arr2'));
        $this->assertNull($entity->get('nullable'));
        $this->assertSame('', $entity->get('readonly'));
    }

    public function testProvidedScalarValueIsUsedAsIs(): void
    {
        $entity = new DataDouble([
            'scalar' => 'hello',
        ]);

        $this->assertSame('hello', $entity->get('scalar'));
    }

    public function testProvidedEmptyStringIsTreatedAsNotSetAndFallsBackToDefault(): void
    {
        $entity = new DataDouble([
            'scalar' => '',
        ]);

        $this->assertSame('', $entity->get('scalar'));
    }

    public function testExplicitNullForNonNullablePropertyFallsBackToDefaultEmptyString(): void
    {
        $entity = new DataDouble([
            'scalar' => null,
        ]);

        $this->assertSame('', $entity->get('scalar'));
    }

    public function testExplicitNullForNullablePropertyIsAcceptedAsDefault(): void
    {
        $entity = new DataDouble([
            'nullable' => null,
        ]);

        $this->assertNull($entity->get('nullable'));
    }

    public function testArrayValueGivenAsArrayIsUsedDirectly(): void
    {
        $entity = new DataDouble([
            'arr' => ['a', 'b', 'c'],
        ]);

        $this->assertSame(['a', 'b', 'c'], $entity->get('arr'));
    }

    public function testArrayValueGivenAsSeparatedStringIsExploded(): void
    {
        $entity = new DataDouble([
            'arr' => 'a' . AbstractData::ARRAY_SEPARATOR . 'b' . AbstractData::ARRAY_SEPARATOR . 'c',
        ]);

        $this->assertSame(['a', 'b', 'c'], $entity->get('arr'));
    }

    public function testNumReflectsLargestArrayPropertyWhenSizesDiffer(): void
    {
        $entity = new DataDouble([
            'arr' => ['a', 'b'],
            'arr2' => ['x', 'y', 'z'],
        ]);

        $this->assertSame(3, $entity->num());
    }

    public function testCheckArraySizesAcceptsEquallySizedArrays(): void
    {
        $entity = new DataDouble([
            'arr' => ['a', 'b'],
            'arr2' => ['x', 'y'],
        ], checkArraySizes: true);

        $this->assertSame(2, $entity->num());
    }

    public function testCheckArraySizesIgnoresEmptyArraysWhenComparingSizes(): void
    {
        $entity = new DataDouble([
            'arr' => ['a', 'b'],
            'arr2' => [],
        ], checkArraySizes: true);

        $this->assertSame(2, $entity->num());
    }

    public function testCheckArraySizesThrowsForMismatchedArraySizesAndNamesTheOffendingKey(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/for arr2/');

        new DataDouble([
            'arr' => ['a', 'b'],
            'arr2' => ['x', 'y', 'z'],
        ], checkArraySizes: true);
    }

    public function testSetUpdatesValueForKnownKey(): void
    {
        $entity = new DataDouble();
        $entity->set('scalar', 'updated');

        $this->assertSame('updated', $entity->get('scalar'));
    }

    public function testSetThrowsForUnknownKey(): void
    {
        $entity = new DataDouble();

        $this->expectException(\InvalidArgumentException::class);

        $entity->set('does_not_exist', 'value');
    }

    public function testSetThrowsWhenCanSetForbidsTheKey(): void
    {
        $entity = new DataDouble();

        $this->expectException(\InvalidArgumentException::class);

        $entity->set('readonly', 'value');
    }

    public function testSetThrowsWhenArrayPropertyIsGivenANonArrayValue(): void
    {
        $entity = new DataDouble();

        $this->expectException(\RuntimeException::class);

        $entity->set('arr', 'not-an-array');
    }

    public function testSetRejectsNullForArrayPropertyThatCannotBeNull(): void
    {
        $entity = new DataDouble();

        $this->expectException(\RuntimeException::class);

        $entity->set('arr', null);
    }

    public function testSetRecalculatesNumWhenArraySizeChanges(): void
    {
        $entity = new DataDouble([
            'arr' => ['a'],
        ]);
        $this->assertSame(1, $entity->num());

        $entity->set('arr', ['a', 'b', 'c']);

        $this->assertSame(3, $entity->num());
    }

    public function testGetThrowsForUnknownKey(): void
    {
        $entity = new DataDouble();

        $this->expectException(\InvalidArgumentException::class);

        $entity->get('does_not_exist');
    }

    public function testHasReturnsFalseForDefaultEmptyValues(): void
    {
        $entity = new DataDouble();

        $this->assertFalse($entity->has('scalar'));
        $this->assertFalse($entity->has('arr'));
        $this->assertFalse($entity->has('nullable'));
    }

    public function testHasReturnsTrueForNonEmptyValues(): void
    {
        $entity = new DataDouble([
            'scalar' => 'value',
            'arr' => ['x'],
        ]);

        $this->assertTrue($entity->has('scalar'));
        $this->assertTrue($entity->has('arr'));
    }

    public function testHasThrowsForUnknownKey(): void
    {
        $entity = new DataDouble();

        $this->expectException(\InvalidArgumentException::class);

        $entity->has('does_not_exist');
    }

    public function testClearResetsAllPropertiesToTheirEmptyDefaults(): void
    {
        $entity = new DataDouble([
            'scalar' => 'value',
            'arr' => ['a', 'b'],
        ]);
        $entity->clear();

        $this->assertSame('', $entity->get('scalar'));
        $this->assertSame([], $entity->get('arr'));
        $this->assertSame(0, $entity->num());
    }

    public function testIsEmptyReturnsTrueForAllDefaultValues(): void
    {
        $entity = new DataDouble();

        $this->assertTrue($entity->isEmpty());
    }

    public function testIsEmptyReturnsFalseWhenAnyPropertyHasAValue(): void
    {
        $entity = new DataDouble([
            'scalar' => 'value',
        ]);

        $this->assertFalse($entity->isEmpty());
    }

    public function testIsEmptyIgnoresPropertiesIdentifiedByIgnoreNonEmptyValue(): void
    {
        $entity = new IgnoringScalarDataDouble([
            'scalar' => 'value',
        ]);

        $this->assertTrue($entity->isEmpty());
    }

    public function testCompleteDataReturnsTheFullInternalDataArray(): void
    {
        $entity = new DataDouble([
            'scalar' => 'value',
            'arr' => ['a'],
        ]);

        $this->assertSame([
            'scalar' => 'value',
            'arr' => ['a'],
            'arr2' => [],
            'nullable' => null,
            'readonly' => '',
        ], $entity->completeData());
    }

    public function testExplodeSplitsStringBySeparator(): void
    {
        $this->assertSame(['a', 'b', 'c'], AbstractData::explode('a' . AbstractData::ARRAY_SEPARATOR . 'b' . AbstractData::ARRAY_SEPARATOR . 'c'));
    }
}

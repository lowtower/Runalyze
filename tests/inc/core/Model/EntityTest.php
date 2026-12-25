<?php

declare(strict_types=1);

namespace Runalyze\Model;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

class EntityTestDouble extends Entity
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

final class IgnoringScalarEntityTestDouble extends EntityTestDouble
{
    protected function ignoreNonEmptyValue(string $key): bool
    {
        return $key === 'scalar';
    }
}

#[Group('default')]
final class EntityTest extends TestCase
{
    public function testEmptyConstructorAppliesDefaultsForEachPropertyType(): void
    {
        $entity = new EntityTestDouble();

        $this->assertSame('', $entity->get('scalar'));
        $this->assertSame([], $entity->get('arr'));
        $this->assertSame([], $entity->get('arr2'));
        $this->assertNull($entity->get('nullable'));
        $this->assertSame('', $entity->get('readonly'));
    }

    public function testProvidedScalarValueIsUsedAsIs(): void
    {
        $entity = new EntityTestDouble([
            'scalar' => 'hello',
        ]);

        $this->assertSame('hello', $entity->get('scalar'));
    }

    public function testProvidedEmptyStringIsTreatedAsNotSetAndFallsBackToDefault(): void
    {
        $entity = new EntityTestDouble([
            'scalar' => '',
        ]);

        $this->assertSame('', $entity->get('scalar'));
    }

    public function testExplicitNullForNonNullablePropertyFallsBackToDefaultEmptyString(): void
    {
        $entity = new EntityTestDouble([
            'scalar' => null,
        ]);

        $this->assertSame('', $entity->get('scalar'));
    }

    public function testExplicitNullForNullablePropertyIsAcceptedAsDefault(): void
    {
        $entity = new EntityTestDouble([
            'nullable' => null,
        ]);

        $this->assertNull($entity->get('nullable'));
    }

    public function testArrayValueGivenAsArrayIsUsedDirectly(): void
    {
        $entity = new EntityTestDouble([
            'arr' => ['a', 'b', 'c'],
        ]);

        $this->assertSame(['a', 'b', 'c'], $entity->get('arr'));
    }

    public function testArrayValueGivenAsSeparatedStringIsExploded(): void
    {
        $entity = new EntityTestDouble([
            'arr' => 'a' . Entity::ARRAY_SEPARATOR . 'b' . Entity::ARRAY_SEPARATOR . 'c',
        ]);

        $this->assertSame(['a', 'b', 'c'], $entity->get('arr'));
    }

    public function testNumReflectsLargestArrayPropertyWhenSizesDiffer(): void
    {
        $entity = new EntityTestDouble([
            'arr' => ['a', 'b'],
            'arr2' => ['x', 'y', 'z'],
        ]);

        $this->assertSame(3, $entity->num());
    }

    public function testCheckArraySizesAcceptsEquallySizedArrays(): void
    {
        $entity = new EntityTestDouble([
            'arr' => ['a', 'b'],
            'arr2' => ['x', 'y'],
        ], checkArraySizes: true);

        $this->assertSame(2, $entity->num());
    }

    public function testCheckArraySizesIgnoresEmptyArraysWhenComparingSizes(): void
    {
        $entity = new EntityTestDouble([
            'arr' => ['a', 'b'],
            'arr2' => [],
        ], checkArraySizes: true);

        $this->assertSame(2, $entity->num());
    }

    public function testCheckArraySizesThrowsForMismatchedArraySizesAndNamesTheOffendingKey(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/for arr2/');

        new EntityTestDouble([
            'arr' => ['a', 'b'],
            'arr2' => ['x', 'y', 'z'],
        ], checkArraySizes: true);
    }

    public function testSetUpdatesValueForKnownKey(): void
    {
        $entity = new EntityTestDouble();
        $entity->set('scalar', 'updated');

        $this->assertSame('updated', $entity->get('scalar'));
    }

    public function testSetThrowsForUnknownKey(): void
    {
        $entity = new EntityTestDouble();

        $this->expectException(\InvalidArgumentException::class);

        $entity->set('does_not_exist', 'value');
    }

    public function testSetThrowsWhenCanSetForbidsTheKey(): void
    {
        $entity = new EntityTestDouble();

        $this->expectException(\InvalidArgumentException::class);

        $entity->set('readonly', 'value');
    }

    public function testSetThrowsWhenArrayPropertyIsGivenANonArrayValue(): void
    {
        $entity = new EntityTestDouble();

        $this->expectException(\RuntimeException::class);

        $entity->set('arr', 'not-an-array');
    }

    public function testSetRejectsNullForArrayPropertyThatCannotBeNull(): void
    {
        $entity = new EntityTestDouble();

        $this->expectException(\RuntimeException::class);

        $entity->set('arr', null);
    }

    public function testSetRecalculatesNumWhenArraySizeChanges(): void
    {
        $entity = new EntityTestDouble([
            'arr' => ['a'],
        ]);
        $this->assertSame(1, $entity->num());

        $entity->set('arr', ['a', 'b', 'c']);

        $this->assertSame(3, $entity->num());
    }

    public function testGetThrowsForUnknownKey(): void
    {
        $entity = new EntityTestDouble();

        $this->expectException(\InvalidArgumentException::class);

        $entity->get('does_not_exist');
    }

    public function testHasReturnsFalseForDefaultEmptyValues(): void
    {
        $entity = new EntityTestDouble();

        $this->assertFalse($entity->has('scalar'));
        $this->assertFalse($entity->has('arr'));
        $this->assertFalse($entity->has('nullable'));
    }

    public function testHasReturnsTrueForNonEmptyValues(): void
    {
        $entity = new EntityTestDouble([
            'scalar' => 'value',
            'arr' => ['x'],
        ]);

        $this->assertTrue($entity->has('scalar'));
        $this->assertTrue($entity->has('arr'));
    }

    public function testHasThrowsForUnknownKey(): void
    {
        $entity = new EntityTestDouble();

        $this->expectException(\InvalidArgumentException::class);

        $entity->has('does_not_exist');
    }

    public function testClearResetsAllPropertiesToTheirEmptyDefaults(): void
    {
        $entity = new EntityTestDouble([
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
        $entity = new EntityTestDouble();

        $this->assertTrue($entity->isEmpty());
    }

    public function testIsEmptyReturnsFalseWhenAnyPropertyHasAValue(): void
    {
        $entity = new EntityTestDouble([
            'scalar' => 'value',
        ]);

        $this->assertFalse($entity->isEmpty());
    }

    public function testIsEmptyIgnoresPropertiesIdentifiedByIgnoreNonEmptyValue(): void
    {
        $entity = new IgnoringScalarEntityTestDouble([
            'scalar' => 'value',
        ]);

        $this->assertTrue($entity->isEmpty());
    }

    public function testCompleteDataReturnsTheFullInternalDataArray(): void
    {
        $entity = new EntityTestDouble([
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
        $this->assertSame(['a', 'b', 'c'], Entity::explode('a' . Entity::ARRAY_SEPARATOR . 'b' . Entity::ARRAY_SEPARATOR . 'c'));
    }
}

<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Tool\Anova\QueryGroup;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Tool\Anova\QueryGroup\EquipmentType as EquipmentTypeQueryGroup;
use Runalyze\Bundle\CoreBundle\Component\Tool\Anova\QueryGroup\Month;
use Runalyze\Bundle\CoreBundle\Component\Tool\Anova\QueryGroup\QueryGroups;
use Runalyze\Bundle\CoreBundle\Component\Tool\Anova\QueryGroup\Sport as SportQueryGroup;
use Runalyze\Bundle\CoreBundle\Component\Tool\Anova\QueryGroup\Type as TypeQueryGroup;
use Runalyze\Bundle\CoreBundle\Component\Tool\Anova\QueryGroup\Year;
use Runalyze\Bundle\CoreBundle\Entity\EquipmentType;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class QueryGroupsTest extends TestCase
{
    public function testGetEnumForEquipmentTypeBuildsExpectedString(): void
    {
        $equipmentType = $this->createStub(EquipmentType::class);
        $equipmentType->method('getId')
            ->willReturn(7);

        $result = QueryGroups::getEnumForEquipmentType($equipmentType);

        $this->assertSame('equipment_7', $result);
    }

    public function testGetGroupReturnsEquipmentTypeQueryGroupForEquipmentPrefixedEnum(): void
    {
        $result = QueryGroups::getGroup('equipment_7', new FakeTranslator());

        $this->assertInstanceOf(EquipmentTypeQueryGroup::class, $result);

        $reflection = new \ReflectionObject($result);
        $property = $reflection->getProperty('EquipmentTypeId');

        $this->assertSame(7, $property->getValue($result));
    }

    public function testGetGroupReturnsMonthForMonthEnum(): void
    {
        $this->assertInstanceOf(Month::class, QueryGroups::getGroup(QueryGroups::MONTH, new FakeTranslator()));
    }

    public function testGetGroupReturnsYearForYearEnum(): void
    {
        $this->assertInstanceOf(Year::class, QueryGroups::getGroup(QueryGroups::YEAR, new FakeTranslator()));
    }

    public function testGetGroupReturnsSportForSportEnum(): void
    {
        $this->assertInstanceOf(SportQueryGroup::class, QueryGroups::getGroup(QueryGroups::SPORT, new FakeTranslator()));
    }

    public function testGetGroupReturnsTypeForTypeEnum(): void
    {
        $this->assertInstanceOf(TypeQueryGroup::class, QueryGroups::getGroup(QueryGroups::TYPE, new FakeTranslator()));
    }

    public function testGetGroupThrowsInvalidArgumentExceptionForUnknownEnum(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        QueryGroups::getGroup('this-is-not-a-real-group', new FakeTranslator());
    }

    public function testGetGroupWithBareEquipmentConstantThrowsArgumentCountErrorNotInvalidArgumentException(): void
    {
        $this->expectException(\ArgumentCountError::class);

        QueryGroups::getGroup(QueryGroups::EQUIPMENT_TYPE, new FakeTranslator());
    }
}

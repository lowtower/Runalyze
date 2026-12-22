<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Tool\Anova\QueryGroup;

use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Tool\Anova\QueryGroup\Month;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Form\Tools\Anova\AnovaData;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class MonthTest extends TestCase
{
    public function testAddSelectionToQueryAddsMonthExtraction(): void
    {
        $queryBuilder = $this->createMock(\Doctrine\ORM\QueryBuilder::class);
        $queryBuilder->expects($this->once())
            ->method('addSelect')
            ->with('MONTH(FROM_UNIXTIME(tr.time)) as m')
            ->willReturn($queryBuilder);

        new Month(new \Runalyze\Tests\Fake\FakeTranslator())->addSelectionToQuery($queryBuilder, 'tr', 'm', 'sp');
    }

    public function testShowEmptyGroupsReturnsTrue(): void
    {
        $this->assertTrue(new Month(new \Runalyze\Tests\Fake\FakeTranslator())->showEmptyGroups());
    }

    public function testLoadAllGroupsForSameYearRangeReturnsOnlyMonthsInRange(): void
    {
        $anovaData = $this->createStub(AnovaData::class);
        $anovaData->method('getDateFrom')
            ->willReturn(new \DateTime('2024-03-15'));
        $anovaData->method('getDateTo')
            ->willReturn(new \DateTime('2024-07-10'));

        $account = $this->createStub(Account::class);

        $result = new Month(new \Runalyze\Tests\Fake\FakeTranslator())->loadAllGroups($account, $anovaData);

        $this->assertSame([3, 4, 5, 6, 7], array_keys($result));
    }

    public function testLoadAllGroupsForRangeCrossingOneYearBoundaryWrapsAround(): void
    {
        $anovaData = $this->createStub(AnovaData::class);
        $anovaData->method('getDateFrom')
            ->willReturn(new \DateTime('2024-10-05'));
        $anovaData->method('getDateTo')
            ->willReturn(new \DateTime('2025-03-20'));

        $account = $this->createStub(Account::class);

        $result = new Month(new \Runalyze\Tests\Fake\FakeTranslator())->loadAllGroups($account, $anovaData);

        $this->assertSame([10, 11, 12, 1, 2, 3], array_keys($result));
    }

    public function testLoadAllGroupsForMultiYearRangeReturnsAllMonths(): void
    {
        $anovaData = $this->createStub(AnovaData::class);
        $anovaData->method('getDateFrom')
            ->willReturn(new \DateTime('2023-01-01'));
        $anovaData->method('getDateTo')
            ->willReturn(new \DateTime('2025-01-01'));

        $account = $this->createStub(Account::class);

        $result = new Month(new \Runalyze\Tests\Fake\FakeTranslator())->loadAllGroups($account, $anovaData);

        $this->assertSame(range(1, 12), array_keys($result));
    }

    public function testGroupsCannotBeLoadedWithoutDateRange(): void
    {
        $anovaData = $this->createStub(AnovaData::class);
        $anovaData->method('getDateFrom')
            ->willReturn(null);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessageIsOrContains('No start date has been selected.');

        new Month(new \Runalyze\Tests\Fake\FakeTranslator())->loadAllGroups($this->createStub(Account::class), $anovaData);
    }
}

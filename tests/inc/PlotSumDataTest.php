<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\Group;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Repository\TrainingRepository;
use Runalyze\Bundle\CoreBundle\Services\SumPlotFactory;
use Runalyze\Configuration;
use Runalyze\Model\Factory;
use Runalyze\Parameter\Application\DistanceUnitSystem;
use Runalyze\Tests\DatabaseTestCase;
use Runalyze\Tests\Fake\FakeTranslator;
use Symfony\Component\HttpFoundation\InputBag;

#[Group('dependsOn')]
#[Group('dependsOnOldDatabase')]
final class PlotSumDataTest extends DatabaseTestCase
{
    public function testThePlotUsesTheSameExplicitAccountForTotalsAndDistanceMode(): void
    {
        $accountId = 1;
        $sportId = 765432;
        $year = (int) date('Y');
        $time = gmmktime(12, 0, 0, 6, 15, $year);
        $this->DB->prepare('INSERT INTO `' . PREFIX . 'sport` (`id`, `accountid`, `name`, `distances`) VALUES (?, ?, ?, 1)')
            ->execute([$sportId, $accountId, 'Test sport']);
        $insert = $this->DB->prepare('INSERT INTO `' . PREFIX . 'training` (`accountid`, `sportid`, `time`, `s`, `distance`) VALUES (?, ?, ?, ?, ?)');
        $insert->execute([$accountId, $sportId, $time, 3600, 17.5]);
        $insert->execute([0, $sportId, $time, 7200, 0]);

        $account = $this->createStub(Account::class);
        $account->method('getId')->willReturn($accountId);
        $repository = $this->createStub(TrainingRepository::class);
        $repository->method('getStartTime')->willReturn($time);

        $accountProperty = new ReflectionProperty(PDOforRunalyze::class, 'accountID');
        $previousAccountId = $accountProperty->getValue($this->DB);
        $distanceUnits = Configuration::General()->distanceUnitSystem();
        $previousUnits = $distanceUnits->valueAsString();
        new Factory()->clearCache('sport');

        try {
            $this->DB->setAccountID(0);
            $distanceUnits->setFromString('metric');
            $query = new InputBag([
                'y' => (string) $year,
                'sportid' => (string) $sportId,
            ]);

            $factory = new SumPlotFactory(new FakeTranslator(), $repository);
            $data = $factory->create($account, $query, '/plot');
            $spec = json_decode($data['chart']['specification'], true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame('monthKM' . $year . '_' . $sportId, $data['chart']['id']);
            $this->assertSame(800, $data['chart']['width']);
            $this->assertSame(500, $data['chart']['height']);
            $this->assertArrayNotHasKey('plot_js', $data);
            $this->assertArrayNotHasKey('plot_div', $data);
            $this->assertSame('category', $spec['xAxis']['type']);
            $this->assertCount(12, $spec['xAxis']['categories']);
            $this->assertSame('km', $spec['yAxes'][0]['formatter']['unit']);
            $this->assertSame('bar', $spec['series'][0]['type']);
            $this->assertSame('activity-totals', $spec['series'][0]['stack']);
            $this->assertSame([5, 17.5], $spec['series'][0]['data'][5]);
            $this->assertEqualsWithDelta(20.0, $spec['yAxes'][0]['max'], PHP_FLOAT_EPSILON);
            $this->assertEqualsWithDelta(1.0, $spec['series'][0]['markings'][0]['from'], PHP_FLOAT_EPSILON);

            $query->set('type', 'week');
            $weekly = $factory->create($account, $query, '/plot');
            $weeklySpec = json_decode($weekly['chart']['specification'], true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame('weekKM' . $year . '_' . $sportId, $weekly['chart']['id']);
            $this->assertCount((int) date('W', mktime(0, 0, 0, 12, 28, $year)), $weeklySpec['xAxis']['categories']);
            $this->assertSame('km', $weeklySpec['yAxes'][0]['formatter']['unit']);
            $this->assertEqualsWithDelta(17.5, array_sum(array_column($weeklySpec['series'][0]['data'], 1)), PHP_FLOAT_EPSILON);
            $query->remove('type');

            $distanceUnits->setFromString(DistanceUnitSystem::IMPERIAL);
            $imperial = $factory->create($account, $query, '/plot');
            $spec = json_decode($imperial['chart']['specification'], true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame('mi', $spec['yAxes'][0]['formatter']['unit']);
            $this->assertEqualsWithDelta(17.5 * DistanceUnitSystem::MILE_MULTIPLIER, $spec['series'][0]['data'][5][1], 0.000001);
            $this->assertEqualsWithDelta(DistanceUnitSystem::MILE_MULTIPLIER, $spec['series'][0]['markings'][0]['from'], 0.000001);

            $distanceUnits->setFromString(DistanceUnitSystem::METRIC);
            $insert->execute([$accountId, $sportId, $time, 3600, 0]);

            $data = $factory->create($account, $query, '/plot');
            $spec = json_decode($data['chart']['specification'], true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame('h', $spec['yAxes'][0]['formatter']['unit']);
            $this->assertSame(1, $spec['yAxes'][0]['minInterval']);
            $this->assertSame([5, 2.0], $spec['series'][0]['data'][5]);

            $this->assertStringContainsString('y=' . $year . '&amp;', (string) $data['navigation_menu']);
            $this->assertStringNotContainsString('y=' . ($year - 1) . '&amp;', (string) $data['navigation_menu']);

            $query->set('y', (string) ($year - 1));
            $invalid = $factory->create($account, $query, '/plot');
            $this->assertNull($invalid['chart']);
            $this->assertSame('There are no data for this timerange.', $invalid['error']);

            $query->set('y', (string) ($year + 1));
            $this->assertNull($factory->create($account, $query, '/plot')['chart']);
        } finally {
            $distanceUnits->setFromString($previousUnits);
            $accountProperty->setValue($this->DB, $previousAccountId);
            new Factory()->clearCache('sport');
        }
    }

    public function testMissingStartTimeDisablesChartsForEveryRequestedRange(): void
    {
        $account = $this->createStub(Account::class);
        $account->method('getId')->willReturn(1);
        $repository = $this->createStub(TrainingRepository::class);
        $repository->method('getStartTime')->willReturn(null);
        $factory = new SumPlotFactory(new FakeTranslator(), $repository);
        $year = (int) date('Y');

        foreach ([
            'week',
            'month',
        ] as $type) {
            foreach ([
                (string) $year,
                'last6months',
                'last12months',
            ] as $range) {
                $data = $factory->create($account, new InputBag([
                    'type' => $type,
                    'y' => $range,
                ]), '/plot');

                $this->assertNull($data['chart']);
                $this->assertSame('There are no data for this timerange.', $data['error']);
                $this->assertStringContainsString('y=' . $year . '&amp;', (string) $data['navigation_menu']);
                $this->assertStringNotContainsString('y=' . ($year - 1) . '&amp;', (string) $data['navigation_menu']);
            }
        }
    }

    public function testAccountWithoutIdIsRejected(): void
    {
        $repository = $this->createMock(TrainingRepository::class);
        $repository->expects($this->never())->method('getStartTime');
        $factory = new SumPlotFactory(new FakeTranslator(), $repository);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Cannot create a sum chart for an account without an ID.');
        $factory->create(new Account(), new InputBag(), '/plot');
    }

    public function testGroupedTrimpKeepsDuplicateTypeLabelsAndStackedTotals(): void
    {
        $accountId = 1;
        $sportId = 765433;
        $firstTypeId = 765434;
        $secondTypeId = 765435;
        $year = (int) date('Y');
        $time = gmmktime(12, 0, 0, 6, 15, $year);
        $this->DB->prepare('INSERT INTO `' . PREFIX . 'sport` (`id`, `accountid`, `name`, `distances`) VALUES (?, ?, ?, 1)')
            ->execute([$sportId, $accountId, 'Test <sport>']);
        $insertType = $this->DB->prepare('INSERT INTO `' . PREFIX . 'type` (`id`, `accountid`, `sportid`, `name`, `abbr`) VALUES (?, ?, ?, ?, ?)');
        $insertType->execute([$firstTypeId, $accountId, $sportId, 'Type A', 'A']);
        $insertType->execute([$secondTypeId, $accountId, $sportId, 'Type B', 'A']);

        $insert = $this->DB->prepare('INSERT INTO `' . PREFIX . 'training` (`accountid`, `sportid`, `typeid`, `time`, `s`, `distance`, `trimp`) VALUES (?, ?, ?, ?, 3600, 10, ?)');
        $insert->execute([$accountId, $sportId, $firstTypeId, $time, 30]);
        $insert->execute([$accountId, $sportId, $secondTypeId, $time, 40]);

        $factory = new Factory($accountId);
        $factory->clearCache('sport');
        $factory->clearCache('type');
        try {
            $account = $this->createStub(Account::class);
            $account->method('getId')->willReturn($accountId);
            $repository = $this->createStub(TrainingRepository::class);
            $repository->method('getStartTime')->willReturn($time);
            $data = new SumPlotFactory(new FakeTranslator(), $repository)->create($account, new InputBag([
                'type' => 'month',
                'y' => (string) $year,
                'sportid' => (string) $sportId,
                'group' => 'types',
                'analysis' => 'trimp',
            ]), '/plot');
            $spec = json_decode($data['chart']['specification'], true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame('', $spec['yAxes'][0]['formatter']['unit']);
            $this->assertArrayNotHasKey('minInterval', $spec['yAxes'][0]);
            $this->assertSame(['without', 'A', 'A (2)'], array_column($spec['series'], 'name'));
            $this->assertSame(array_fill(0, 3, 'activity-totals'), array_column($spec['series'], 'stack'));
            $this->assertEqualsWithDelta(70.0, $spec['yAxes'][0]['max'], PHP_FLOAT_EPSILON);
            $this->assertEqualsWithDelta(6.0, $spec['series'][0]['markings'][0]['from'], PHP_FLOAT_EPSILON);
            $this->assertSame([5, 0.0], $spec['series'][0]['data'][5]);
            $values = [$spec['series'][1]['data'][5][1], $spec['series'][2]['data'][5][1]];
            sort($values, SORT_NUMERIC);
            $this->assertSame([30.0, 40.0], $values);
            $this->assertStringContainsString('Test &lt;sport&gt;', (string) $data['navigation_menu']);
            $this->assertStringNotContainsString('Test <sport>', (string) $data['navigation_menu']);
        } finally {
            $factory->clearCache('sport');
            $factory->clearCache('type');
        }
    }
}

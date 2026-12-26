<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Services\Import;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Services\ElevationCorrection\Strategy\StrategyInterface;
use Runalyze\Bundle\CoreBundle\Services\Import\ElevationCorrection;

#[Group('default')]
final class ElevationCorrectionTest extends TestCase
{
    public function testReturnsNothingWithoutCoordinates(): void
    {
        $strategy = $this->createMock(StrategyInterface::class);
        $strategy->expects($this->never())
            ->method('loadAltitudeData');
        $correction = new ElevationCorrection([$strategy]);

        $this->assertNull($correction->loadAltitudeData([], []));
        $this->assertNull($correction->getLastSuccessfulStrategy());
    }

    public function testNonMatchingArraySizes(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ElevationCorrection([])->loadAltitudeData([49.9, 49.8], [7.7]);
    }

    public function testReturnsTheAltitudesOfTheFirstPossibleStrategy(): void
    {
        $impossible = $this->createStub(StrategyInterface::class);
        $impossible->method('isPossible')
            ->willReturn(false);
        $possible = $this->createStub(StrategyInterface::class);
        $possible->method('isPossible')
            ->willReturn(true);
        $possible->method('loadAltitudeData')
            ->willReturn([123, 121, 115]);
        $correction = new ElevationCorrection([$impossible, $possible]);

        $this->assertSame([123, 121, 115], $correction->loadAltitudeData([49.9, 49.8, 49.7], [7.7, 7.6, 7.5]));
        $this->assertSame($possible, $correction->getLastSuccessfulStrategy());
    }
}

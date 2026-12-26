<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Model\Prognosis;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Model\Prognosis\Bock;

#[Group('default')]
final class BockTest extends TestCase
{
    public function testWithoutReferenceTime(): void
    {
        $this->assertFalse(new Bock()->areValuesValid());
    }

    /**
     * Remember: Formulas used in Bock's generator do not match to his tables
     */
    public function testPrognosisFromTwoResults(): void
    {
        $bock = new Bock(10.0, 30 * 60, 21.1, 65 * 60);
        $this->assertEqualsWithDelta(8 * 60 + 37, $bock->getSeconds(3.0), 1);
        $this->assertEqualsWithDelta(14 * 60 + 37, $bock->getSeconds(5.0), 1);
        $this->assertEqualsWithDelta(30 * 60, $bock->getSeconds(10.0), 1);
        $this->assertEqualsWithDelta(65 * 60, $bock->getSeconds(21.1), 1);
        $this->assertEqualsWithDelta(133 * 60 + 14, $bock->getSeconds(42.2), 1);

        $bock = new Bock(10.0, 30 * 60, 21.1, 70 * 60);
        $this->assertEqualsWithDelta(7 * 60 + 39, $bock->getSeconds(3.0), 1);
        $this->assertEqualsWithDelta(13 * 60 + 40, $bock->getSeconds(5.0), 1);
        $this->assertEqualsWithDelta(30 * 60, $bock->getSeconds(10.0), 1);
        $this->assertEqualsWithDelta(70 * 60, $bock->getSeconds(21.1), 1);
        $this->assertEqualsWithDelta(153 * 60 + 42, $bock->getSeconds(42.2), 1);

        $bock = new Bock(10.0, 40 * 60, 21.1, 90 * 60);
        $this->assertEqualsWithDelta(10 * 60 + 49, $bock->getSeconds(3.0), 1);
        $this->assertEqualsWithDelta(18 * 60 + 51, $bock->getSeconds(5.0), 1);
        $this->assertEqualsWithDelta(40 * 60, $bock->getSeconds(10.0), 1);
        $this->assertEqualsWithDelta(90 * 60, $bock->getSeconds(21.1), 1);
        $this->assertEqualsWithDelta(191 * 60 + 4, $bock->getSeconds(42.2), 1);
    }

    /**
     * Real world example with nearly identical pace: the longer result is even
     * slightly faster per km, so no valid Bock curve exists (e < 1).
     */
    public function testNearlyEqualPaceIsInvalid(): void
    {
        $bock = new Bock(8.9, 53 * 60 + 16, 5.72, 34 * 60 + 24);

        $this->assertEqualsWithDelta(0.989078, $bock->getE(), 0.000001);
        $this->assertEqualsWithDelta(367.777973, $bock->getK(), 0.000001);
        $this->assertFalse($bock->areValuesValid());
    }

    #[DataProvider('unusableResults')]
    public function testUnusableResultsAreInvalid(float $distance1, float $time1, float $distance2, float $time2): void
    {
        $this->assertFalse(new Bock($distance1, $time1, $distance2, $time2)->areValuesValid());
    }

    /**
     * @return iterable<string, array{float, float, float, float}>
     */
    public static function unusableResults(): iterable
    {
        yield 'only one result' => [10.0, 2400.0, 0.0, 0.0];
        yield 'result without time' => [10.0, 2400.0, 21.1, 0.0];
        yield 'equal distances' => [10.0, 2400.0, 10.0, 2500.0];
        yield 'much faster over nearly the same distance' => [10.0, 3600.0, 10.01, 1800.0];
    }
}

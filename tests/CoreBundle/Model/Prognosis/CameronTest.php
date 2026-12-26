<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Model\Prognosis;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Model\Prognosis\Cameron;

#[Group('default')]
final class CameronTest extends TestCase
{
    public function testWithoutReferenceTime(): void
    {
        $this->assertFalse(new Cameron()->areValuesValid());
    }

    public function testSimplePrognosis(): void
    {
        $cameron = new Cameron(2.0, 14 * 60 + 20);

        $this->assertTrue($cameron->areValuesValid());
        $this->assertEqualsWithDelta(22.357 * 60, $cameron->getSeconds(3.0), 0.1);
    }

    public function testMyCurrentResult(): void
    {
        $cameron = new Cameron(5.0, 16 * 60 + 32);

        $this->assertTrue($cameron->areValuesValid());
        $this->assertEqualsWithDelta(9 * 60 + 33, $cameron->getSeconds(3.0), 1);
        $this->assertEqualsWithDelta(16 * 60 + 32, $cameron->getSeconds(5.0), 1);
        $this->assertEqualsWithDelta(34 * 60 + 26, $cameron->getSeconds(10.0), 1);
        $this->assertEqualsWithDelta(60 * 60 + 15 * 60 + 56, $cameron->getSeconds(21.1), 1);
        $this->assertEqualsWithDelta(2 * 60 * 60 + 41 * 60 + 22, $cameron->getSeconds(42.2), 1);
    }

    public function testAreValuesValidIsTrueForPositiveReferenceResult(): void
    {
        $cameron = new Cameron(10.0, 2550.0);

        $this->assertTrue($cameron->areValuesValid());
    }

    public function testGetSecondsReturnsReferenceResultUnchangedForReferenceDistance(): void
    {
        $cameron = new Cameron(10.0, 2550.0);

        $this->assertEqualsWithDelta(2550.0, $cameron->getSeconds(10.0), 0.01);
    }

    public function testGetSecondsPredictsShorterDistance(): void
    {
        $cameron = new Cameron(10.0, 2550.0);

        $this->assertEqualsWithDelta(1224.17, $cameron->getSeconds(5.0), 0.01);
    }

    public function testGetSecondsPredictsHalfMarathonDistance(): void
    {
        $cameron = new Cameron(10.0, 2550.0);

        $this->assertEqualsWithDelta(5622.21, $cameron->getSeconds(21.0975), 0.01);
    }

    public function testGetSecondsReturnsNullForZeroDistance(): void
    {
        $cameron = new Cameron(10.0, 2550.0);

        $this->assertNull($cameron->getSeconds(0.0));
    }

    public function testGetSecondsReturnsNullWhenValuesAreNotValid(): void
    {
        $cameron = new Cameron();

        $this->assertNull($cameron->getSeconds(10.0));
    }
}

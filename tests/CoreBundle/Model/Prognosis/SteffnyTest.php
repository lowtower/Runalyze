<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Model\Prognosis;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Model\Prognosis\Steffny;

#[Group('default')]
final class SteffnyTest extends TestCase
{
    public function testWithoutReferenceTime(): void
    {
        $this->assertFalse(new Steffny()->areValuesValid());
    }

    public function testReferenceTimeOver10k(): void
    {
        $steffny = new Steffny(10.0, 41 * 60);

        $this->assertTrue($steffny->areValuesValid());

        $this->assertEqualsWithDelta(41 * 60, $steffny->getSeconds(10.0), 0.001);
        $this->assertEqualsWithDelta(20 * 60, $steffny->getSeconds(5.0), 0.001);
    }

    public function testReferenceResultsOfSimilarPerformance(): void
    {
        $steffny = new Steffny(9.9, 40 * 60 + 35);
        $this->assertEqualsWithDelta(41 * 60, $steffny->getSeconds(10.0), 1);

        $steffny = new Steffny(5.1, 20 * 60 + 24);
        $this->assertEqualsWithDelta(41 * 60, $steffny->getSeconds(10.0), 0.001);

        $steffny = new Steffny(5.0, 20 * 60);
        $this->assertEqualsWithDelta(41 * 60, $steffny->getSeconds(10.0), 0.001);

        $steffny = new Steffny(3.0, 11 * 60 + 40);
        $this->assertEqualsWithDelta(11 * 60 + 40, $steffny->getSeconds(3.0), 1);
        $this->assertEqualsWithDelta(20 * 60, $steffny->getSeconds(5.0), 1);
        $this->assertEqualsWithDelta(41 * 60, $steffny->getSeconds(10.0), 1);

        $steffny = new Steffny(1.5, 5 * 60 + 40);
        $this->assertEqualsWithDelta(5 * 60 + 40, $steffny->getSeconds(1.5), 1);
        $this->assertEqualsWithDelta(11 * 60 + 40, $steffny->getSeconds(3.0), 1);
        $this->assertEqualsWithDelta(20 * 60, $steffny->getSeconds(5.0), 1);
        $this->assertEqualsWithDelta(41 * 60, $steffny->getSeconds(10.0), 1);

        $steffny = new Steffny(10.1, 41 * 60 + 25);
        $this->assertEqualsWithDelta(41 * 60, $steffny->getSeconds(10.0), 1);

        $steffny = new Steffny(21.0, 90 * 60 + 11);
        $this->assertEqualsWithDelta(90 * 60 + 36, $steffny->getSeconds(21.0975), 1);
        $this->assertEqualsWithDelta(41 * 60, $steffny->getSeconds(10.0), 1);

        $steffny = new Steffny(21.0975, 90 * 60 + 36);
        $this->assertEqualsWithDelta(90 * 60 + 36, $steffny->getSeconds(21.0975), 1);
        $this->assertEqualsWithDelta(41 * 60, $steffny->getSeconds(10.0), 1);
    }

    public function testInSeconds(): void
    {
        $steffny = new Steffny(1.5, 4 * 60 + 30);

        $this->assertEqualsWithDelta(4 * 60 + 30, $steffny->getSeconds(1.5), 1);
        $this->assertEqualsWithDelta(9 * 60 + 20, $steffny->getSeconds(3.0), 1);
        $this->assertEqualsWithDelta(16 * 60 + 6, $steffny->getSeconds(5.0), 1);
        $this->assertEqualsWithDelta(33 * 60 + 12, $steffny->getSeconds(10.0), 1);
        $this->assertEqualsWithDelta(73 * 60 + 22, $steffny->getSeconds(21.0975), 2);
        $this->assertEqualsWithDelta(154 * 60 + 49, $steffny->getSeconds(42.195), 5);
        $this->assertEqualsWithDelta(464 * 60 + 27 - 25 * 60 - 11, $steffny->getSeconds(100.0), 20);
    }

    /**
     * Test halfmarathon table, see page 148.
     */
    public function testHalfmarathonTable(): void
    {
        $Requirements = [
            [[62, 30], [2, 18, 0]],
            [[60, 0], [2, 12, 30]],
            [[57, 30], [2, 7, 0]],
            [[55, 0], [2, 1, 30]],
            [[52, 30], [1, 56, 0]],
            [[50, 0], [1, 50, 30]],
            [[47, 30], [1, 45, 0]],
            [[45, 0], [1, 39, 30]],
            [[42, 30], [1, 34, 0]],
            [[40, 0], [1, 28, 30]],
            [[37, 30], [1, 23, 0]],
            [[35, 0], [1, 17, 30]],
            [[32, 30], [1, 12, 0]],
            [[30, 0], [1, 6, 30]],
            [[27, 30], [1, 1, 0]],
            [[26, 30], [0, 58, 34]],
        ];

        foreach ($Requirements as $Requirement) {
            $steffny = new Steffny(10.0, $Requirement[0][0] * 60.0 + $Requirement[0][1]);
            $this->assertEqualsWithDelta(
                $Requirement[1][0] * 3600.0 + $Requirement[1][1] * 60.0 + $Requirement[1][2],
                $steffny->getSeconds(21.0975),
                15,
                'Prediction failed for 10k in ' . ($Requirement[0][0]) . ':' . $Requirement[0][1]
            );
        }
    }

    /**
     * Test marathon table, see page 183.
     */
    public function testMarathonTable(): void
    {
        $Requirements = [
            [[62, 30], [4, 55, 0]],
            [[60, 0], [4, 40, 0]],
            [[57, 30], [4, 28, 20]],
            [[55, 0], [4, 16, 40]],
            [[52, 30], [4, 5, 0]],
            [[50, 0], [3, 53, 20]],
            [[47, 30], [3, 41, 40]],
            [[45, 0], [3, 30, 0]],
            [[42, 30], [3, 18, 20]],
            [[40, 0], [3, 6, 40]],
            [[37, 30], [2, 55, 0]],
            [[35, 0], [2, 43, 20]],
            [[32, 30], [2, 31, 40]],
            [[30, 0], [2, 20, 0]],
            [[27, 30], [2, 8, 20]],
            [[26, 30], [2, 3, 39]],
        ];

        foreach ($Requirements as $Requirement) {
            $steffny = new Steffny(10.0, $Requirement[0][0] * 60.0 + $Requirement[0][1]);

            $this->assertEqualsWithDelta(
                $Requirement[1][0] * 3600.0 + $Requirement[1][1] * 60.0 + $Requirement[1][2],
                $steffny->getSeconds(42.195),
                5 * 60,
                'Prediction failed for 10k in ' . ($Requirement[0][0]) . ':' . $Requirement[0][1]
            );
        }
    }

    public function testAreValuesValidIsTrueForRealisticReferenceResult(): void
    {
        $steffny = new Steffny(10.0, 2550.0);

        $this->assertTrue($steffny->areValuesValid());
    }

    public function testGetSecondsReturnsReferenceResultUnchangedForReferenceDistance(): void
    {
        $steffny = new Steffny(10.0, 2550.0);

        $this->assertEqualsWithDelta(2550.0, $steffny->getSeconds(10.0), 0.01);
    }

    public function testGetSecondsInterpolatesForShorterDistance(): void
    {
        $steffny = new Steffny(10.0, 2550.0);

        $this->assertEqualsWithDelta(1245.0, $steffny->getSeconds(5.0), 0.5);
    }

    public function testGetSecondsExtrapolatesForHalfMarathonDistance(): void
    {
        $steffny = new Steffny(10.0, 2550.0);

        $this->assertEqualsWithDelta(5635.5, $steffny->getSeconds(21.0975), 0.5);
    }

    public function testPrognosisForTheReferenceDistanceBelow10kIsTheReferenceTime(): void
    {
        $steffny = new Steffny(5.0, 1200.0);

        $this->assertTrue($steffny->areValuesValid());
        $this->assertEqualsWithDelta(1200.0, $steffny->getSeconds(5.0), 0.5);
    }
}

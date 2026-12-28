<?php

declare(strict_types=1);

namespace App\Tests\Model\Trackdata\Climb;

use App\Model\Trackdata\Climb\ClimbProfile;

final class ClimbProfileTest extends \PHPUnit\Framework\TestCase
{
    public function testEmptyConstructor(): void
    {
        $profile = new ClimbProfile();
        $this->assertCount(0, $profile);
        $this->assertEmpty($profile->getDistances());
        $this->assertEmpty($profile->getElevations());
    }

    public function testCount(): void
    {
        $this->assertCount(3, new ClimbProfile([1.0, 1.0, 1.0], [17, 42, 31]));
    }

    public function testThatWrongArraySizesAreCatched(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new ClimbProfile([1, 2, 3], [0]);
    }

    public function testThatSegmentsWithoutDistanceCantBeAdded(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new ClimbProfile()->addSegment(0.0, 17);
    }

    public function testExampleProfile(): void
    {
        $profile = new ClimbProfile();
        $profile->addSegment(1.0, 50);
        $profile->addSegment(2.0, 80);
        $profile->addSegment(1.0, 69);
        $profile->addSegment(0.2, 30);

        $this->assertCount(4, $profile);
        $this->assertEquals([1.0, 2.0, 1.0, 0.2], $profile->getDistances());
        $this->assertEquals([50, 80, 69, 30], $profile->getElevations());
        $this->assertEquals([0.05, 0.04, 0.069, 0.15], $profile->getGradients());
        $this->assertEquals([[1.0, 0.05], [2.0, 0.04], [1.0, 0.069], [0.2, 0.15]], $profile->getDistancesWithGradients());
    }

    public function testGradientsKeepDecimalsOfElevations(): void
    {
        $profile = new ClimbProfile([0.1, 0.2], [5.5, 0.8]);

        $this->assertEqualsWithDelta([0.055, 0.004], $profile->getGradients(), 0.0001);
        $this->assertEqualsWithDelta([[0.1, 0.055], [0.2, 0.004]], $profile->getDistancesWithGradients(), 0.0001);
    }

    public function testProfileGenerationForInvalidArguments(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        ClimbProfile::getClimbProfileFor([1.0, 2.0, 3.0], [10, 25]);
    }

    public function testProfileGeneration(): void
    {
        $profile = ClimbProfile::getClimbProfileFor(
            [0.0, 0.5, 1.0, 2.0, 5.0, 5.9, 6.1, 6.3],
            [0, 10, 20, 50, 100, 120, 130, 140],
            1.0
        );

        $this->assertCount(5, $profile);
        $this->assertEqualsWithDelta([1.0, 1.0, 3.0, 1.1, 0.2], $profile->getDistances(), 0.0001);
        $this->assertEqualsWithDelta([20, 30, 50, 30, 10], $profile->getElevations(), 0.0001);
    }

    public function testProfileGenerationSkipsSamplesWithMissingValues(): void
    {
        $profile = ClimbProfile::getClimbProfileFor([0.0, 1.0, null, 3.0], [500, null, 505, 520], 1.0);

        $this->assertSame([3.0], $profile->getDistances());
        $this->assertSame([20], $profile->getElevations());
    }
}

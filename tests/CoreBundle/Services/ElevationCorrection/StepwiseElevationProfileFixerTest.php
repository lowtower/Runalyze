<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Services\ElevationCorrection;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Services\ElevationCorrection\StepwiseElevationProfileFixer;

#[Group('default')]
final class StepwiseElevationProfileFixerTest extends TestCase
{
    /**
     * @return iterable<string, array{int, list<int>}>
     */
    public static function provideProfilesWithoutSteps(): iterable
    {
        yield 'empty' => [5, []];
        yield 'elevation changes within a group' => [5, [1, 1, 1, 1, 1, 2, 2, 2, 42, 2, 3, 3, 3, 3, 3]];
        yield 'two points' => [5, [6, 6]];
        yield 'shorter than one group' => [8, [6, 6, 6, 6, 6, 6]];
    }

    /**
     * @param list<int> $profile
     */
    #[DataProvider('provideProfilesWithoutSteps')]
    public function testProfileWithoutStepsIsNotChanged(int $groupSize, array $profile): void
    {
        $fixer = new StepwiseElevationProfileFixer($groupSize);

        $this->assertFalse($fixer->isProfileStepwise($profile));
        $this->assertSame($profile, $fixer->fixStepwiseElevations($profile));
    }

    /**
     * @return iterable<string, array{int, list<int>, list<int>}>
     */
    public static function provideStepwiseProfiles(): iterable
    {
        yield 'odd group size' => [3, [6, 6, 6, 9, 9, 9, 15, 15, 15, 0, 0, 0], [6, 6, 7, 8, 9, 11, 13, 15, 8, 0, 0, 0]];
        yield 'even group size' => [4, [0, 0, 0, 0, 4, 4, 4, 4, 0, 0], [0, 0, 1, 2, 3, 4, 3, 1, 0, 0]];
        yield 'groups with the same elevation' => [3, [0, 0, 0, 0, 0, 0, 15, 15, 15, 0, 0, 0], [0, 0, 0, 3, 6, 9, 12, 15, 8, 0, 0, 0]];
    }

    /**
     * @param list<int> $profile
     * @param list<int> $expected
     */
    #[DataProvider('provideStepwiseProfiles')]
    public function testElevationsAreInterpolatedBetweenTheSteps(int $groupSize, array $profile, array $expected): void
    {
        $fixer = new StepwiseElevationProfileFixer($groupSize);

        $this->assertTrue($fixer->isProfileStepwise($profile));
        $this->assertEquals($expected, $fixer->fixStepwiseElevations($profile));
    }

    public function testInterpolationUsesTheDistances(): void
    {
        $profile = [0, 0, 0, 9, 9, 9, 15, 15, 15, 0, 0, 0];
        $distances = [0, 1, 2.5, 3, 4, 6, 6.5, 7, 8, 10, 10, 11];

        $this->assertEquals(
            [0, 0, 5, 6, 9, 13, 14, 15, 10, 0, 0, 0],
            new StepwiseElevationProfileFixer(3)->fixStepwiseElevations($profile, $distances)
        );
    }

    public function testElevationsAreNotChangedWithoutMovement(): void
    {
        $profile = [0, 0, 0, 9, 9, 9];

        $this->assertSame($profile, new StepwiseElevationProfileFixer(3)->fixStepwiseElevations($profile, [5, 5, 5, 5, 5, 5]));
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\Component\Activity\Tool;

use App\Bridge\Activity\Calculation\ClimbScore;
use App\Bridge\Activity\Calculation\FietsIndex;
use App\Bridge\Activity\Calculation\RamerDouglasPeucker;
use App\Component\Activity\Tool\ClimbScoreAnalysis;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('default')]
final class ClimbScoreAnalysisTest extends TestCase
{
    private ClimbScoreAnalysis $analysis;

    protected function setUp(): void
    {
        $this->analysis = new ClimbScoreAnalysis(new RamerDouglasPeucker(), new FietsIndex(), new ClimbScore());
    }

    public function testTrimmedProfileUsesTheLastTimestampAtRepeatedDistances(): void
    {
        $result = $this->analysis->analyze(
            [0, 0, 0, 0.25, 0.5, 1, 1, 2],
            [500, 100, 100, 125, 150, 200, 200, 0]
        );

        $this->assertNotNull($result);
        $this->assertEqualsWithDelta(2.643856, $result['score'], 0.000001);
        $this->assertSame(100.0, $result['percentageHilly']);
        $this->assertSame([[
            'indexStart' => 1,
            'indexEnd' => 5,
            'distanceStart' => 0.0,
            'distance' => 1.0,
            'elevation' => 100.0,
            'gradient' => 10.0,
            'category' => '4',
            'scoreFietsSum' => 1.0,
        ]], $result['climbs']);
    }

    public function testMixedProfileKeepsTheOriginalClimbAndFlatShare(): void
    {
        $result = $this->analysis->analyze([0, 0, 0.5, 1, 1.5, 2], [0, 100, 150, 100, 100, 0]);

        $this->assertNotNull($result);
        $this->assertEqualsWithDelta(100 / 3, $result['percentageFlat'], 0.000001);
        $this->assertEqualsWithDelta(200 / 3, $result['percentageHilly'], 0.000001);
        $this->assertSame(0.5, $result['climbs'][0]['scoreFietsSum']);
        $this->assertSame('4', $result['climbs'][0]['category']);
        $this->assertEqualsWithDelta(1.748938, $result['score'], 0.000001);
    }

    public function testFirstSlopeIncludesTheDistanceBeforeTheFirstInteriorSample(): void
    {
        $result = $this->analysis->analyze([0, 0.1, 0.4, 0.5, 1, 2], [0, 100, 100, 100, 120, 0]);

        $this->assertNotNull($result);
        $this->assertEqualsWithDelta(40, $result['percentageFlat'], 0.000001);
        $this->assertSame([], $result['climbs']);
    }

    public function testQuarterPointAtTheCategoryBoundaryIsIncluded(): void
    {
        $result = $this->analysis->analyze([0, 0.144, 0.279, 1], [0, 1600, 1615, 0]);

        $this->assertNotNull($result);
        $this->assertSame(0.25, $result['climbs'][0]['scoreFietsSum']);
        $this->assertSame('5', $result['climbs'][0]['category']);
    }

    public function testFlatProfileHasNoClimbs(): void
    {
        $result = $this->analysis->analyze([0, 0.1, 0.3, 0.5, 1], [0, 100, 100, 100, 0]);

        $this->assertNotNull($result);
        $this->assertSame([], $result['climbs']);
        $this->assertSame(0.0, $result['score']);
        $this->assertSame(100.0, $result['percentageFlat']);
    }

    public function testInvalidProfilesDoNotProducePartialScores(): void
    {
        $this->assertNull($this->analysis->analyze(null, null));
        $this->assertNull($this->analysis->analyze([0, 1, 2], [0, 1, 2]));
        $this->assertNull($this->analysis->analyze([0, 1, 2, 3], [0, 1, 2]));
        $this->assertNull($this->analysis->analyze([0, 1, 2, 3], [0, null, 2, 3]));
        $this->assertNull($this->analysis->analyze([0, 1, 1, 3], [0, 1, 2, 3]));
        $this->assertNull($this->analysis->analyze([0, 2, 1, 3], [0, 1, 2, 3]));
    }
}

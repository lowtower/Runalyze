<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\ElevationDistanceModifier;
use Runalyze\Calculation\Elevation\DistanceModifier;
use Runalyze\Configuration\Category\VO2max;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class ElevationDistanceModifierTest extends TestCase
{
    public function testSimpleModification(): void
    {
        $Modifier = new ElevationDistanceModifier(10, 200, 100, 2, -1);

        $this->assertEqualsWithDelta(0.3, $Modifier->additionalDistance(), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(10.3, $Modifier->correctedDistance(), PHP_FLOAT_EPSILON);
    }

    public function testNoModification(): void
    {
        $Modifier = new ElevationDistanceModifier(10, 0, 0, 0, 0);

        $this->assertEqualsWithDelta(0.0, $Modifier->additionalDistance(), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(10.0, $Modifier->correctedDistance(), PHP_FLOAT_EPSILON);
    }

    public function testNegativeModification(): void
    {
        $Modifier = new ElevationDistanceModifier(10, 200, 500, 2, -1);

        $this->assertSame(-0.1, $Modifier->additionalDistance());
        $this->assertEqualsWithDelta(9.9, $Modifier->correctedDistance(), PHP_FLOAT_EPSILON);
    }

    public function testConfigurationSettings(): void
    {
        $VO2maxConfig = new VO2max(new FakeTranslator());
        $Modifier = new DistanceModifier(10, 100, 100, $VO2maxConfig);

        $addition = 0.1 * $VO2maxConfig->correctionForPositiveElevation() + 0.1 * $VO2maxConfig->correctionForNegativeElevation();

        $this->assertSame($addition, $Modifier->additionalDistance());
        $this->assertSame(10 + $addition, $Modifier->correctedDistance());
    }

    public function testMissingDistanceAndElevationsAreTreatedAsZero(): void
    {
        $modifier = new ElevationDistanceModifier(null, null, null, 2, -1);

        $this->assertSame(0.0, $modifier->additionalDistance());
        $this->assertSame(0.0, $modifier->correctedDistance());

        $modifier = new ElevationDistanceModifier(10.0, null, 500, 2, -1);

        $this->assertSame(-0.5, $modifier->additionalDistance());
        $this->assertSame(9.5, $modifier->correctedDistance());
    }

    public function testIndependentCorrectionFactorsDoNotAffectOtherDistances(): void
    {
        $first = new ElevationDistanceModifier(10.0, 200, 100, 2, -1);
        $second = new ElevationDistanceModifier(10.0, 200, 100, 4, -2);

        $this->assertSame(10.3, $first->correctedDistance());
        $this->assertSame(10.6, $second->correctedDistance());
        $this->assertSame(10.3, $first->correctedDistance());
    }
}

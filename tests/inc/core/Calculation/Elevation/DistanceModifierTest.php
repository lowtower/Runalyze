<?php

declare(strict_types=1);

namespace Runalyze\Calculation\Elevation;

use PHPUnit\Framework\Attributes\Group;
use Runalyze\Configuration\Category\VO2max;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class DistanceModifierTest extends \PHPUnit\Framework\TestCase
{
    public function testSimpleModification(): void
    {
        $Modifier = new DistanceModifier(10, 200, 100);
        $Modifier->setCorrectionValues(+2, -1);

        $this->assertEqualsWithDelta(0.3, $Modifier->additionalDistance(), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(10.3, $Modifier->correctedDistance(), PHP_FLOAT_EPSILON);
    }

    public function testNoModification(): void
    {
        $Modifier = new DistanceModifier(10);

        $this->assertEqualsWithDelta(0.0, $Modifier->additionalDistance(), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(10.0, $Modifier->correctedDistance(), PHP_FLOAT_EPSILON);
    }

    public function testNegativeModification(): void
    {
        $Modifier = new DistanceModifier(10, 200, 500);
        $Modifier->setCorrectionValues(+2, -1);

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
}

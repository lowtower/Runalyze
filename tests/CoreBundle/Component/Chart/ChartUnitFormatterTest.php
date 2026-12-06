<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Chart;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Chart\ChartUnitFormatter;
use Runalyze\Metrics\Common\Unit\Simple;
use Runalyze\Metrics\Time\Unit\Hours;
use Runalyze\Metrics\Velocity\Unit\SecondsPerKilometer;

#[Group('default')]
final class ChartUnitFormatterTest extends TestCase
{
    public function testFormatsConvertedPaceInSeconds(): void
    {
        $this->assertSame([
            'kind' => 'pace-seconds',
            'unit' => '/km',
        ], ChartUnitFormatter::forConvertedValue(new SecondsPerKilometer()));
    }

    public function testKeepsDecimalPrecisionOfConvertedUnit(): void
    {
        $this->assertSame([
            'kind' => 'number',
            'unit' => 'h',
            'decimals' => 1,
        ], ChartUnitFormatter::forConvertedValue(new Hours()));
    }

    public function testUsesDefaultPrecisionForPlainUnit(): void
    {
        $this->assertSame([
            'kind' => 'number',
            'unit' => 'bpm',
        ], ChartUnitFormatter::forConvertedValue(new Simple('bpm')));
    }
}

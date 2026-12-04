<?php

declare(strict_types=1);

namespace Runalyze\Tests\Metrics\Common;

use Runalyze\Metrics\Common\FormattableUnitInterface;
use Runalyze\Metrics\Common\JavaScriptFormatter;
use Runalyze\Metrics\Common\UnitInterface;
use Runalyze\Metrics\Velocity\Unit\SecondsPerKilometer;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class JavaScriptFormatterTest extends \PHPUnit\Framework\TestCase
{
    public function testFormatterForPaceInTimeFormatUnit(): void
    {
        $expected = "function(d){return Math.floor(Math.round(d)/60) + ':' + (Math.round(d)%60 < 10 ? '0' : '') + Math.round(d)%60 + ' /km';}";

        $this->assertSame($expected, JavaScriptFormatter::getFormatter(new SecondsPerKilometer()));
    }

    public function testFormatterForFormattableUnit(): void
    {
        $unit = new class() implements UnitInterface, FormattableUnitInterface {
            public function getAppendix(): string
            {
                return 'km';
            }

            public function toBaseUnit(mixed $valueInThisUnit): mixed
            {
                return $valueInThisUnit;
            }

            public function fromBaseUnit(mixed $valueInBaseUnit): mixed
            {
                return $valueInBaseUnit;
            }

            public function getDecimals(): int
            {
                return 3;
            }
        };

        $this->assertSame("function(d){return (d).toFixed(3) + ' km';}", JavaScriptFormatter::getFormatter($unit));
    }

    public function testFormatterForUnitWithJavaScriptConversion(): void
    {
        $unit = new class() implements UnitInterface {
            public function getAppendix(): string
            {
                return '%';
            }

            public function toBaseUnit(mixed $valueInThisUnit): mixed
            {
                return $valueInThisUnit;
            }

            public function fromBaseUnit(mixed $valueInBaseUnit): mixed
            {
                return $valueInBaseUnit;
            }

            public function getJavaScriptConversion(): string
            {
                return 'd*100';
            }
        };

        $this->assertSame("function(d){return d*100 + ' %';}", JavaScriptFormatter::getFormatter($unit));
    }

    public function testFormatterForPlainUnit(): void
    {
        $unit = new class() implements UnitInterface {
            public function getAppendix(): string
            {
                return 'bpm';
            }

            public function toBaseUnit(mixed $valueInThisUnit): mixed
            {
                return $valueInThisUnit;
            }

            public function fromBaseUnit(mixed $valueInBaseUnit): mixed
            {
                return $valueInBaseUnit;
            }
        };

        $this->assertSame("function(d){return Math.round(d*100)/100 + ' bpm';}", JavaScriptFormatter::getFormatter($unit));
    }

    public function testTransformerForUnitWithFactor(): void
    {
        $unit = new class() implements UnitInterface {
            public function getAppendix(): string
            {
                return 'km';
            }

            public function toBaseUnit(mixed $valueInThisUnit): mixed
            {
                return $valueInThisUnit * 1000;
            }

            public function fromBaseUnit(mixed $valueInBaseUnit): mixed
            {
                return $valueInBaseUnit / 1000;
            }

            public function getFactorFromBaseUnit(): float
            {
                return 0.001;
            }
        };

        $this->assertSame('function(d){return d*0.001;}', JavaScriptFormatter::getTransformer($unit));
    }

    public function testTransformerForUnitWithDividend(): void
    {
        $unit = new class() implements UnitInterface {
            public function getAppendix(): string
            {
                return 'min/km';
            }

            public function toBaseUnit(mixed $valueInThisUnit): mixed
            {
                return 60 / $valueInThisUnit;
            }

            public function fromBaseUnit(mixed $valueInBaseUnit): mixed
            {
                return 60 / $valueInBaseUnit;
            }

            public function getDividendFromBaseUnit(): int
            {
                return 60;
            }
        };

        $this->assertSame('function(d){return d==0?0:60/d;}', JavaScriptFormatter::getTransformer($unit));
    }

    public function testTransformerForBaseUnit(): void
    {
        $unit = new class() implements UnitInterface {
            public function getAppendix(): string
            {
                return 'bpm';
            }

            public function toBaseUnit(mixed $valueInThisUnit): mixed
            {
                return $valueInThisUnit;
            }

            public function fromBaseUnit(mixed $valueInBaseUnit): mixed
            {
                return $valueInBaseUnit;
            }
        };

        $this->assertSame('function(d){return d;}', JavaScriptFormatter::getTransformer($unit));
    }

    public function testTransformerForUnsupportedUnit(): void
    {
        $unit = new class() implements UnitInterface {
            public function getAppendix(): string
            {
                return 'x';
            }

            public function toBaseUnit(mixed $valueInThisUnit): mixed
            {
                return $valueInThisUnit * 42;
            }

            public function fromBaseUnit(mixed $valueInBaseUnit): mixed
            {
                return $valueInBaseUnit / 42;
            }
        };

        $this->expectException(\InvalidArgumentException::class);

        JavaScriptFormatter::getTransformer($unit);
    }
}

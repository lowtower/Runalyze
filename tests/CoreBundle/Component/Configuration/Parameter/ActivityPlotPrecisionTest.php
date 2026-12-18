<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Configuration\Parameter;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\ActivityPlotPrecision;
use Runalyze\Tests\Fake\FakeTranslator;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Group('default')]
final class ActivityPlotPrecisionTest extends TestCase
{
    protected ActivityPlotPrecision $object;

    protected function setUp(): void
    {
        $this->object = new ActivityPlotPrecision(new FakeTranslator());
    }

    public function testDefaultValueIsTwoHundredPoints(): void
    {
        $this->assertSame('200points', $this->object->value());
        $this->assertTrue($this->object->byPoints());
        $this->assertFalse($this->object->byDistance());
        $this->assertSame(200, $this->object->numberOfPoints());
    }

    public function testAssignsDistanceBasedOption(): void
    {
        $this->object->set('100m');

        $this->assertTrue($this->object->byDistance());
        $this->assertFalse($this->object->byPoints());
        $this->assertSame(100, $this->object->distanceStep());
    }

    public function testAssignsPointsBasedOption(): void
    {
        $this->object->set('200points');

        $this->assertFalse($this->object->byDistance());
        $this->assertTrue($this->object->byPoints());
        $this->assertSame(200, $this->object->numberOfPoints());
    }

    #[DataProvider('distanceOptionProvider')]
    public function testAllDistanceOptionsReportCorrectStep(string $option, int $expectedStep): void
    {
        $this->object->set($option);

        $this->assertTrue($this->object->byDistance());
        $this->assertSame($expectedStep, $this->object->distanceStep());
    }

    /**
     * @return \Iterator<string, array<(int|string)>>
     */
    public static function distanceOptionProvider(): \Iterator
    {
        yield '50m' => ['50m', 50];
        yield '100m' => ['100m', 100];
        yield '200m' => ['200m', 200];
        yield '500m' => ['500m', 500];
    }

    #[DataProvider('pointsOptionProvider')]
    public function testAllPointsOptionsReportCorrectCount(string $option, int $expectedCount): void
    {
        $this->object->set($option);

        $this->assertTrue($this->object->byPoints());
        $this->assertSame($expectedCount, $this->object->numberOfPoints());
    }

    /**
     * @return \Iterator<string, array<(int|string)>>
     */
    public static function pointsOptionProvider(): \Iterator
    {
        yield '50points' => ['50points', 50];
        yield '100points' => ['100points', 100];
        yield '1000points' => ['1000points', 1000];
    }

    public function testUnknownValueFallsBackToDefault(): void
    {
        $this->object->set('50m');
        $this->object->set('unknown');

        $this->assertSame('200points', $this->object->value());
    }

    public function testOptionsUseInjectedTranslator(): void
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(static fn (string $id): string => 'translated: ' . $id);

        $parameter = new ActivityPlotPrecision($translator);

        $this->assertSame([
            '50m' => 'translated: every 50m a data point',
            '100m' => 'translated: every 100m a data point',
            '200m' => 'translated: every 200m a data point',
            '500m' => 'translated: every 500m a data point',
            '50points' => 'translated: max. 50 data points',
            '100points' => 'translated: max. 100 data points',
            '200points' => 'translated: max. 200 data points (recommended)',
            '300points' => 'translated: max. 300 data points',
            '400points' => 'translated: max. 400 data points',
            '500points' => 'translated: max. 500 data points',
            '750points' => 'translated: max. 750 data points',
            '1000points' => 'translated: max. 1000 data points',
        ], $parameter->options());
    }
}

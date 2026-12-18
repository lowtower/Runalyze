<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Value;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\TrainingEffect;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\TrainingEffectLevel;
use Runalyze\Tests\Fake\FakeTranslator;
use Runalyze\Tests\Fake\LegacyStateFixture;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Group('default')]
final class TrainingEffectTest extends TestCase
{
    public function testLowerBoundary(): void
    {
        $effect = new TrainingEffect(new FakeTranslator(), 0.0);

        $this->assertEqualsWithDelta(0.0, $effect->value(), PHP_FLOAT_EPSILON);
    }

    public function testUpperBoundary(): void
    {
        $effect = new TrainingEffect(new FakeTranslator(), 5.0);

        $this->assertEqualsWithDelta(5.0, $effect->value(), PHP_FLOAT_EPSILON);
    }

    public function testInvalidValueTooSmall(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new TrainingEffect(new FakeTranslator(), -0.1);
    }

    public function testInvalidValueTooBig(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new TrainingEffect(new FakeTranslator(), 5.1);
    }

    public function testInvalidValueNonNumeric(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new TrainingEffect(new FakeTranslator(), false);
    }

    public function testInvalidValueString(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new TrainingEffect(new FakeTranslator(), 'foobar');
    }

    public function testValidValueZero(): void
    {
        $effect = new TrainingEffect(new FakeTranslator(), 0.0);

        $this->assertEqualsWithDelta(0.0, $effect->value(), PHP_FLOAT_EPSILON);
    }

    public function testValidCommaValue(): void
    {
        $effect = new TrainingEffect(new FakeTranslator(), '3,5');

        $this->assertEqualsWithDelta(3.5, $effect->value(), PHP_FLOAT_EPSILON);
    }

    public function testSimpleValue(): void
    {
        $Effect = new TrainingEffect(new FakeTranslator(), 3.1);

        $this->assertTrue($Effect->isKnown());
        $this->assertEqualsWithDelta(3.1, $Effect->value(), PHP_FLOAT_EPSILON);
        $this->assertSame(TrainingEffectLevel::IMPROVING, $Effect->level());

        $this->assertEqualsWithDelta(2.9, $Effect->set(2.9)->value(), PHP_FLOAT_EPSILON);
        $this->assertSame(TrainingEffectLevel::MAINTAINING, $Effect->level());

        $this->assertFalse($Effect->set(null)->isKnown());
    }

    public function testFormattingValues(): void
    {
        new LegacyStateFixture()->run(function (): void {
            $this->assertSame('', TrainingEffect::format(null));
            $this->assertEquals('3.1', TrainingEffect::format(3.14));
            $this->assertEquals('5.0', TrainingEffect::format(5.0));
            $this->assertSame('0.0', TrainingEffect::format(0.0));
        });
    }

    public function testUnknownValue(): void
    {
        $Effect = new TrainingEffect(new FakeTranslator());

        $this->assertFalse($Effect->isKnown());
        $this->assertSame('', $Effect->string());
        $this->assertSame('', $Effect->shortDescription());
        $this->assertSame('', $Effect->description());
        $this->assertEquals(0, $Effect->numericValue());
        $this->assertNull($Effect->value());
        $this->assertNull($Effect->level());
    }

    public function testLabelAndUnitUseExplicitTranslatorWithoutRegistry(): void
    {
        new LegacyStateFixture()->run(function (): void {
            $translator = $this->createStub(TranslatorInterface::class);
            $translator->method('trans')->willReturnCallback(static fn (string $id): string => 'translated: ' . $id);

            $value = new TrainingEffect($translator, 3.1);

            $this->assertSame('translated: (Aerob) Training Effect', $value->label());
            $this->assertSame('', $value->unit());
            $this->assertSame('3.1', $value->string());
            $this->assertSame('translated: Improving Fitness', $value->shortDescription());
            $this->assertSame('translated: Improves your aerobic fitness if repeated as part of your weekly training program.', $value->description());
        });
    }

    public function testStaticFormatRejectsOutOfRangeValueWithoutTranslator(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new LegacyStateFixture()->run(static function (): void {
            TrainingEffect::format(5.1);
        });
    }
}

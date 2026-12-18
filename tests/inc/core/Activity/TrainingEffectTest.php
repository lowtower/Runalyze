<?php

declare(strict_types=1);

namespace Runalyze\Activity;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Tests\Fake\FakeTranslator;
use Runalyze\Tests\Fake\LegacyStateFixture;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Group('default')]
final class TrainingEffectTest extends TestCase
{
    public function testLowerBoundary(): void
    {
        $effect = new TrainingEffect(0.0, new FakeTranslator());

        $this->assertEqualsWithDelta(0.0, $effect->value(), PHP_FLOAT_EPSILON);
    }

    public function testUpperBoundary(): void
    {
        $effect = new TrainingEffect(5.0, new FakeTranslator());

        $this->assertEqualsWithDelta(5.0, $effect->value(), PHP_FLOAT_EPSILON);
    }

    public function testInvalidValueTooSmall(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new TrainingEffect(-0.1, new FakeTranslator());
    }

    public function testInvalidValueTooBig(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new TrainingEffect(5.1, new FakeTranslator());
    }

    public function testInvalidValueNonNumeric(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new TrainingEffect(false, new FakeTranslator());
    }

    public function testInvalidValueString(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new TrainingEffect('foobar', new FakeTranslator());
    }

    public function testValidValueZero(): void
    {
        $effect = new TrainingEffect(0.0, new FakeTranslator());

        $this->assertEqualsWithDelta(0.0, $effect->value(), PHP_FLOAT_EPSILON);
    }

    public function testValidCommaValue(): void
    {
        $effect = new TrainingEffect('3,5', new FakeTranslator());

        $this->assertEqualsWithDelta(3.5, $effect->value(), PHP_FLOAT_EPSILON);
    }

    public function testSimpleValue(): void
    {
        $Effect = new TrainingEffect(3.1, new FakeTranslator());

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
        $Effect = new TrainingEffect(translator: new FakeTranslator());

        $this->assertFalse($Effect->isKnown());
        $this->assertSame('', $Effect->string());
        $this->assertSame('', $Effect->shortDescription());
        $this->assertSame('', $Effect->description());
        $this->assertEquals(0, $Effect->numericValue());
        $this->assertNull($Effect->value());
        $this->assertNull($Effect->level());
    }

    public function testLabelAndUnitUseExplicitTranslator(): void
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(static fn (string $id): string => 'translated: ' . $id);

        $value = new TrainingEffect(3.1, $translator);

        $this->assertSame('translated: (Aerob) Training Effect', $value->label());
        $this->assertSame('', $value->unit());
        $this->assertSame('3.1', $value->string());
        $this->assertSame('translated: Improving Fitness', $value->shortDescription());
        $this->assertSame('translated: Improves your aerobic fitness if repeated as part of your weekly training program.', $value->description());
    }

    public function testStaticFormatRejectsOutOfRangeValueWithoutTranslator(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new LegacyStateFixture()->run(static function (): void {
            TrainingEffect::format(5.1);
        });
    }
}

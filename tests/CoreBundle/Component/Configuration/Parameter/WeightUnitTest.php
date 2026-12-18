<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Configuration\Parameter;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\WeightUnit;
use Runalyze\Tests\Fake\FakeTranslator;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Group('default')]
final class WeightUnitTest extends TestCase
{
    protected WeightUnit $object;

    protected function setUp(): void
    {
        $this->object = new WeightUnit(new FakeTranslator());
    }

    public function testKilograms(): void
    {
        $this->object->set(WeightUnit::KG);

        $this->assertTrue($this->object->isKG());
        $this->assertFalse($this->object->isPounds());
        $this->assertFalse($this->object->isStones());
    }

    public function testPounds(): void
    {
        $this->object->set(WeightUnit::POUNDS);

        $this->assertFalse($this->object->isKG());
        $this->assertTrue($this->object->isPounds());
        $this->assertFalse($this->object->isStones());
    }

    public function testStones(): void
    {
        $this->object->set(WeightUnit::STONES);

        $this->assertFalse($this->object->isKG());
        $this->assertFalse($this->object->isPounds());
        $this->assertTrue($this->object->isStones());
    }

    public function testOptionsUseInjectedTranslator(): void
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(static fn (string $id): string => 'translated: ' . $id);

        $parameter = new WeightUnit($translator);

        $this->assertSame([
            WeightUnit::KG => 'translated: kilograms',
            WeightUnit::POUNDS => 'translated: pounds',
            WeightUnit::STONES => 'translated: stones',
        ], $parameter->options());
    }

    public function testUnitReturnsConfiguredSymbol(): void
    {
        $this->assertSame(WeightUnit::KG, $this->object->unit());
        $this->object->set(WeightUnit::POUNDS);
        $this->assertSame(WeightUnit::POUNDS, $this->object->unit());
        $this->object->set(WeightUnit::STONES);
        $this->assertSame(WeightUnit::STONES, $this->object->unit());
    }
}

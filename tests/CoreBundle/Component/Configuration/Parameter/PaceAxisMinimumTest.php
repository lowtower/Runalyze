<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Configuration\Parameter;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\PaceAxisLimit;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\PaceAxisMinimum;
use Runalyze\Tests\Fake\FakeTranslator;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Group('default')]
final class PaceAxisMinimumTest extends TestCase
{
    protected PaceAxisMinimum $object;

    protected function setUp(): void
    {
        $this->object = new PaceAxisMinimum(new FakeTranslator());
    }

    public function testDefaultValueIsAutomatic(): void
    {
        $this->assertSame(PaceAxisLimit::AUTO, $this->object->value());
        $this->assertTrue($this->object->automatic());
    }

    public function testSettingAStringValueDisablesAutomatic(): void
    {
        $this->object->set('60');

        $this->assertSame('60', $this->object->value());
        $this->assertFalse($this->object->automatic());
    }

    public function testSettingAnIntegerValueIsSilentlyCoercedInsteadOfThrowing(): void
    {
        $this->object->set(60);

        $this->assertSame(60, $this->object->value());
        $this->assertFalse($this->object->automatic());
    }

    public function testUnknownValueFallsBackToDefault(): void
    {
        $this->object->set('60');
        $this->object->set('not-a-valid-pace');

        $this->assertSame(PaceAxisLimit::AUTO, $this->object->value());
        $this->assertTrue($this->object->automatic());
    }

    public function testOptionsUseInjectedTranslator(): void
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(static fn (string $id): string => 'translated: ' . $id);

        $parameter = new PaceAxisMinimum($translator);

        $this->assertSame([
            0 => 'translated: automatic',
            60 => '1:00/km',
            120 => '2:00/km',
            180 => '3:00/km',
            240 => '4:00/km',
            300 => '5:00/km',
            360 => '6:00/km',
            420 => '7:00/km',
            480 => '8:00/km',
            540 => '9:00/km',
            600 => '10:00/km',
            660 => '11:00/km',
            720 => '12:00/km',
            780 => '13:00/km',
            840 => '14:00/km',
            900 => '15:00/km',
        ], $parameter->options());
    }
}

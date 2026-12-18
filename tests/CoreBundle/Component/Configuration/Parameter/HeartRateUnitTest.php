<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Configuration\Parameter;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\HeartRateUnit;
use Runalyze\Tests\Fake\FakeTranslator;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Group('default')]
final class HeartRateUnitTest extends TestCase
{
    protected HeartRateUnit $object;

    protected function setUp(): void
    {
        $this->object = new HeartRateUnit(new FakeTranslator());
    }

    public function testValues(): void
    {
        $this->assertFalse($this->object->isBPM());
        $this->assertTrue($this->object->isHRmax());
        $this->assertFalse($this->object->isHRreserve());

        $this->object->set(HeartRateUnit::BPM);
        $this->assertTrue($this->object->isBPM());
        $this->assertFalse($this->object->isHRmax());
        $this->assertFalse($this->object->isHRreserve());

        $this->object->set(HeartRateUnit::HRRESERVE);
        $this->assertFalse($this->object->isBPM());
        $this->assertFalse($this->object->isHRmax());
        $this->assertTrue($this->object->isHRreserve());
    }

    public function testOptionsUseInjectedTranslator(): void
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(static fn (string $id): string => 'translated: ' . $id);

        $parameter = new HeartRateUnit($translator);

        $this->assertSame([
            HeartRateUnit::BPM => 'translated: absolute value',
            HeartRateUnit::HRMAX => 'translated: &#37; HRmax',
            HeartRateUnit::HRRESERVE => 'translated: &#37; HRreserve',
        ], $parameter->options());
    }
}

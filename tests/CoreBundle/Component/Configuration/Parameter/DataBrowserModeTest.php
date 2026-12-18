<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Configuration\Parameter;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\DataBrowserMode;
use Runalyze\Tests\Fake\FakeTranslator;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Group('default')]
final class DataBrowserModeTest extends TestCase
{
    protected DataBrowserMode $object;

    protected function setUp(): void
    {
        $this->object = new DataBrowserMode(new FakeTranslator());
    }

    public function testMode(): void
    {
        $this->assertTrue($this->object->showWeek());
        $this->assertFalse($this->object->showMonth());

        $this->object->set(DataBrowserMode::MONTH);
        $this->assertFalse($this->object->showWeek());
        $this->assertTrue($this->object->showMonth());
    }

    public function testOptionsUseInjectedTranslator(): void
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(static fn (string $id): string => 'translated: ' . $id);

        $parameter = new DataBrowserMode($translator);

        $this->assertSame([
            DataBrowserMode::WEEK => 'translated: Week view',
            DataBrowserMode::MONTH => 'translated: Month view',
        ], $parameter->options());
    }
}

<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Configuration\Parameter;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\ActivityCreationMode;
use Runalyze\Tests\Fake\FakeTranslator;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Group('default')]
final class ActivityCreationModeTest extends TestCase
{
    protected ActivityCreationMode $object;

    protected function setUp(): void
    {
        $this->object = new ActivityCreationMode(new FakeTranslator());
    }

    public function testModes(): void
    {
        $this->object->set(ActivityCreationMode::UPLOAD);
        $this->assertEquals(true, $this->object->usesUpload());
        $this->assertEquals(false, $this->object->usesForm());

        $this->object->set(ActivityCreationMode::FORM);
        $this->assertEquals(false, $this->object->usesUpload());
        $this->assertEquals(true, $this->object->usesForm());
    }

    public function testOptionsUseInjectedTranslator(): void
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(static fn (string $id): string => 'translated: ' . $id);

        $parameter = new ActivityCreationMode($translator);

        $this->assertSame([
            ActivityCreationMode::UPLOAD => 'translated: Upload form',
            ActivityCreationMode::FORM => 'translated: Standard form',
        ], $parameter->options());
    }
}

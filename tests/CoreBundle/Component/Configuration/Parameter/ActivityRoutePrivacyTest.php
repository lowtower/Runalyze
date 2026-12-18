<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Configuration\Parameter;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\ActivityRoutePrivacy;
use Runalyze\Tests\Fake\FakeTranslator;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Group('default')]
final class ActivityRoutePrivacyTest extends TestCase
{
    protected ActivityRoutePrivacy $object;

    protected function setUp(): void
    {
        $this->object = new ActivityRoutePrivacy(new FakeTranslator());
    }

    public function testValues(): void
    {
        $this->assertEquals(true, $this->object->showAlways());
        $this->assertEquals(false, $this->object->showNever());
        $this->assertEquals(false, $this->object->showRace());

        $this->object->set(ActivityRoutePrivacy::NEVER);
        $this->assertEquals(false, $this->object->showAlways());
        $this->assertEquals(true, $this->object->showNever());
        $this->assertEquals(false, $this->object->showRace());

        $this->object->set(ActivityRoutePrivacy::RACE);
        $this->assertEquals(false, $this->object->showAlways());
        $this->assertEquals(false, $this->object->showNever());
        $this->assertEquals(true, $this->object->showRace());
    }

    public function testOptionsUseInjectedTranslator(): void
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(static fn (string $id): string => 'translated: ' . $id);

        $parameter = new ActivityRoutePrivacy($translator);

        $this->assertSame([
            ActivityRoutePrivacy::NEVER => 'translated: never',
            ActivityRoutePrivacy::RACE => 'translated: only for race results',
            ActivityRoutePrivacy::ALWAYS => 'translated: always',
        ], $parameter->options());
    }
}

<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Weather;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\Condition;
use Runalyze\Profile\Weather\WeatherConditionProfile;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class ConditionTest extends TestCase
{
    private Condition $object;

    protected function setUp(): void
    {
        $this->object = new Condition(0, new FakeTranslator());
    }

    public function testConditions(): void
    {
        foreach (Condition::completeList() as $id) {
            $this->object->set($id);

            $this->assertEquals($id, $this->object->id());
            $this->assertMatchesRegularExpression('/^<i class="weather(?: |")/', $this->object->icon()->code());
            $this->assertNotEmpty($this->object->string());
        }
    }

    public function testUnknown(): void
    {
        $this->object->set(WeatherConditionProfile::UNKNOWN);

        $this->assertTrue($this->object->isUnknown());
        $this->assertSame('<i class="weather"></i>', $this->object->icon()->code());
    }

    public function testWrongId(): void
    {
        $this->object->set('foobar');
        $this->assertTrue($this->object->isUnknown());
    }
}

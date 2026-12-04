<?php

declare(strict_types=1);

namespace Runalyze\Export\Share;

use Runalyze\View\Activity\Context;

#[\PHPUnit\Framework\Attributes\Group('dependsOn')]
#[\PHPUnit\Framework\Attributes\Group('dependsOnOldFactory')]
final class TypesTest extends \PHPUnit\Framework\TestCase
{
    public function testAllConstructors(): void
    {
        $context = new Context(0, 0, translator: new \Runalyze\Tests\Fake\FakeTranslator());

        $expected = [
            Types::TWITTER => Twitter::class,
            Types::FACEBOOK => Facebook::class,
            Types::GOOGLE_PLUS => GooglePlus::class,
            Types::HTML => Html::class,
            Types::IFRAME => IFrame::class,
        ];
        $actual = [];

        foreach (Types::getEnum() as $typeid) {
            $actual[$typeid] = Types::get($typeid, $context)::class;
        }

        $this->assertEquals($expected, $actual);
    }
}

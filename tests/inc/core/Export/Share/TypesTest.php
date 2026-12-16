<?php

declare(strict_types=1);

namespace Runalyze\Export\Share;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class TypesTest extends TestCase
{
    public function testAllConstructors(): void
    {
        $context = $this->createStub(ActivityPresentationContext::class);

        $expected = [
            Types::TWITTER => Twitter::class,
            Types::FACEBOOK => Facebook::class,
            Types::GOOGLE_PLUS => GooglePlus::class,
            Types::HTML => Html::class,
            Types::IFRAME => IFrame::class,
        ];
        $actual = [];

        foreach (Types::getEnum() as $typeid) {
            $actual[$typeid] = Types::get($typeid, $context, translator: new FakeTranslator())::class;
        }

        $this->assertEquals($expected, $actual);
    }
}

<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Export\Share;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Activity\Export\Share\Facebook;
use Runalyze\Bundle\CoreBundle\Component\Activity\Export\Share\GooglePlus;
use Runalyze\Bundle\CoreBundle\Component\Activity\Export\Share\Html;
use Runalyze\Bundle\CoreBundle\Component\Activity\Export\Share\IFrame;
use Runalyze\Bundle\CoreBundle\Component\Activity\Export\Share\Twitter;
use Runalyze\Bundle\CoreBundle\Component\Activity\Export\Share\Types;
use Runalyze\Tests\Fake\FakeTranslator;
use Runalyze\Tests\Fake\LegacyStateFixture;
use Runalyze\Translation\TranslatorRegistry;

#[Group('default')]
final class TypesTest extends TestCase
{
    public function testInvalidTypeIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Invalid type id "999".');

        Types::get(999, $this->createStub(ActivityPresentationContext::class), new FakeTranslator());
    }

    public function testFactoryDoesNotInitializeGlobalTranslator(): void
    {
        new LegacyStateFixture()->run(function (): void {
            $context = $this->createStub(ActivityPresentationContext::class);
            $translator = new FakeTranslator();

            $expected = [
                Types::TWITTER => 'Twitter',
                Types::FACEBOOK => 'Facebook',
                Types::GOOGLE_PLUS => 'Google+',
                Types::HTML => 'HTML',
                Types::IFRAME => 'Widget',
            ];

            foreach (Types::getEnum() as $typeId) {
                $this->assertSame($expected[$typeId], Types::get($typeId, $context, $translator)->name());
            }
            $this->assertFalse(TranslatorRegistry::has());
        });
    }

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

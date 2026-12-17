<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Export\File;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Activity\Export\File\Fitlog;
use Runalyze\Bundle\CoreBundle\Component\Activity\Export\File\Gpx;
use Runalyze\Bundle\CoreBundle\Component\Activity\Export\File\Kml;
use Runalyze\Bundle\CoreBundle\Component\Activity\Export\File\Tcx;
use Runalyze\Bundle\CoreBundle\Component\Activity\Export\File\Types;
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

            foreach (Types::getEnum() as $typeId) {
                $this->assertSame($typeId, Types::get($typeId, $context, $translator)->enum());
            }

            $this->assertFalse(TranslatorRegistry::has());
        });
    }

    public function testAllConstructors(): void
    {
        $translator = new FakeTranslator();
        $context = $this->createStub(ActivityPresentationContext::class);

        $expectedClasses = [
            Types::TCX => Tcx::class,
            Types::GPX => Gpx::class,
            Types::KML => Kml::class,
            Types::FITLOG => Fitlog::class,
        ];

        foreach (Types::getEnum() as $typeid) {
            $instance = Types::get($typeid, $context, $translator);

            $this->assertInstanceOf(
                $expectedClasses[$typeid],
                $instance,
                sprintf('Types::get(%d) did not return the expected exporter.', $typeid)
            );
        }
    }
}

<?php

declare(strict_types=1);

namespace Runalyze\Export\File;

use Runalyze\Tests\Fake\FakeTranslator;
use Runalyze\View\Activity\Context;

#[\PHPUnit\Framework\Attributes\Group('dependsOn')]
#[\PHPUnit\Framework\Attributes\Group('dependsOnOldFactory')]
final class TypesTest extends \PHPUnit\Framework\TestCase
{
    public function testAllConstructors(): void
    {
        $translator = new FakeTranslator();
        $context = new Context(0, 0, translator: $translator);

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

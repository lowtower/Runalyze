<?php

declare(strict_types=1);

namespace Runalyze\Export\File;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class TypesTest extends TestCase
{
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

<?php

declare(strict_types=1);

namespace Runalyze\View\Leaflet;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Bundle\CoreBundle\Component\Map\ActivityMapSettings;
use Runalyze\Bundle\CoreBundle\Component\Map\ActivityRoute;
use Runalyze\Model\Route\Entity as RouteEntity;
use Runalyze\Model\Trackdata\Entity;
use Runalyze\Parser\Activity\Common\Data\Pause\Pause;
use Runalyze\Tests\Fake\FakeTranslator;
use Runalyze\Translation\TranslatorRegistry;

#[Group('default')]
final class ActivityTest extends TestCase
{
    public function testThatMapWorksWithPausesButWithoutTimeArray(): void
    {
        $route = new RouteEntity([
            RouteEntity::GEOHASHES => ['u0v90mey4wr9', 'u0v90rp9092c', 'u0v90xh7kdtg'],
        ]);
        $trackdata = new Entity([
            Entity::DISTANCE => [0, 1, 2],
            Entity::TIME => [],
        ]);
        $trackdata->pauses()->add(new Pause(123, 10));

        $activity = new Activity('test', $route, $trackdata);

        $this->assertFalse($activity->isEmpty());
        $data = $activity->data();
        $this->assertSame(['start', 'end'], array_column(array_column($data['markers'], 'icon'), 'type'));
        $this->assertArrayNotHasKey('segmentsInfo', $data);
    }

    public function testExplicitTranslatorDoesNotRequireRegisteredTranslator(): void
    {
        $translator = new FakeTranslator();
        $configuration = new RunalyzeConfigurationList($translator, [
            'activity-view.GMAP_PATH_PRECISION' => '1',
            'activity-view.GMAP_PATH_BREAK' => 'no',
        ]);
        $route = new RouteEntity([
            RouteEntity::GEOHASHES => ['u0v90mey4wr9', 'u0v90rp9092c', 'u0v90xh7kdtg'],
        ]);
        $property = new ReflectionProperty(TranslatorRegistry::class, 'translator');
        $originalTranslator = $property->getValue();
        TranslatorRegistry::reset();

        try {
            $modern = new ActivityRoute('test', $route, $translator, ActivityMapSettings::fromConfiguration($configuration));
            $legacy = new Activity('test', $route, translator: $translator, configuration: $configuration);

            $this->assertFalse($modern->isEmpty());
            $this->assertSame($modern->data(), $legacy->data());
            $this->assertFalse(TranslatorRegistry::has());
        } finally {
            $property->setValue(null, $originalTranslator);
        }
    }

    public function testRouteWithoutPositionDataIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Route needs position data.');

        new Activity('test', new RouteEntity());
    }
}

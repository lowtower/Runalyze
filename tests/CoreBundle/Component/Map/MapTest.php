<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Map;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Map\Map;
use Runalyze\Bundle\CoreBundle\Component\Map\Route;
use Symfony\Component\DomCrawler\Crawler;

#[Group('default')]
final class MapTest extends TestCase
{
    public function testMapWithoutNonEmptyRoutesRendersNothing(): void
    {
        $map = new Map('map-42', 'OpenStreetMap', false, 'Map unavailable');
        $this->assertSame('', $map->code());

        $map->addRoute(new Route('42'));
        $this->assertSame('', $map->code());
    }

    public function testMapRendersEscapedConfigurationAndPreservesRouteOrder(): void
    {
        $id = 'map-"42';
        $layer = 'Layer "</script><script>alert(1)</script>';
        $error = '<Map unavailable> & "retry"';
        $map = new Map($id, $layer, true, $error, 200, 300);
        $first = new Route('route-42');
        $first->addSegment([[50.0, 8.0], [50.5, 8.5]]);
        $first->addMarker(50.0, 8.0, $first->startIcon(), '<strong>Start & finish</strong>');

        $second = new Route('43');
        $second->addSegment([[51.0, 9.0]]);

        $map->addRoute($first);
        $map->addRoute(new Route('99'));
        $map->addRoute($second);
        $map->setBounds([
            'lat.min' => 50.0,
            'lng.min' => 8.0,
            'lat.max' => 51.0,
            'lng.max' => 9.0,
        ]);

        $html = $map->code();
        $crawler = new Crawler($html);
        $element = $crawler->filter('div.map');

        $this->assertCount(1, $element);
        $this->assertCount(0, $crawler->filter('script'));
        $this->assertSame($id, $element->attr('id'));
        $this->assertSame('height:200px;width:300px;', $element->attr('style'));
        $this->assertSame($error, $element->attr('data-map-error'));

        $configuration = json_decode((string) $element->attr('data-runalyze-map'), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame($layer, $configuration['layer']);
        $this->assertTrue($configuration['scroll']);
        $this->assertSame([[50, 8], [51, 9]], $configuration['bounds']);
        $this->assertSame([0, 43], array_column($configuration['routes'], 'id'));
        $this->assertSame(0, $configuration['activeRoute']);
        $this->assertSame('<strong>Start & finish</strong>', $configuration['routes'][0]['markers'][0]['tooltip']);
        $this->assertArrayNotHasKey('boundsBeforeRoutes', $configuration);
    }

    public function testDefaultMapHasNoInlineDimensionsOrBounds(): void
    {
        $map = new Map('map-42', 'OpenStreetMap', false, 'Map unavailable');
        $route = new Route('42');
        $route->addSegment([[50.0, 8.0]]);

        $map->addRoute($route);

        $element = new Crawler($map->code())->filter('div.map');
        $this->assertNull($element->attr('style'));
        $configuration = json_decode((string) $element->attr('data-runalyze-map'), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame([], $configuration['bounds']);
        $this->assertFalse($configuration['scroll']);
        $this->assertSame(42, $configuration['activeRoute']);
    }

    public function testUnserializableRouteRendersEscapedErrorInsteadOfMap(): void
    {
        $map = new Map('map-42', 'OpenStreetMap', false, '<Map unavailable>');
        $route = new Route('42');
        $route->addSegment([[NAN, 8.0]]);

        $map->addRoute($route);

        $this->assertSame('<p><em>&lt;Map unavailable&gt;</em></p>', $map->code());
    }
}

<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Twig;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DomCrawler\Crawler;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFilter;
use Twig\TwigFunction;

#[Group('default')]
final class LeafletMacroTest extends TestCase
{
    /**
     * @param array<string, mixed> $options
     */
    private function renderMap(array $options): Crawler
    {
        $twig = new Environment(
            new FilesystemLoader(dirname(__DIR__, 3) . '/templates'),
            [
                'autoescape' => 'html',
            ]
        );
        $twig->addFunction(new TwigFunction('config', fn (): null => null));
        $twig->addFilter(new TwigFilter('trans', static fn (string $message): string => $message));

        return new Crawler($twig->createTemplate(
            '{% import "_macro/leaflet.html.twig" as leaflet %}{{ leaflet.map("map", options) }}'
        )->render([
            'options' => $options,
        ]));
    }

    public function testMapLayerIsEncodedAsDataInsteadOfJavaScript(): void
    {
        $layer = 'x");alert(1);//</script><script>alert(2)</script>';
        $crawler = $this->renderMap([
            'layer' => $layer,
        ]);
        $this->assertCount(0, $crawler->filter('script'));
        $map = $crawler->filter('#map');
        $this->assertCount(1, $map);
        $data = json_decode((string) $map->attr('data-runalyze-map'), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame($layer, $data['layer']);
        $this->assertFalse($data['scroll']);
        $this->assertSame([], $data['routes']);
        $this->assertSame([], $data['bounds']);
        $this->assertTrue($data['boundsBeforeRoutes']);
        $this->assertSame([0, 0], $data['boundsPadding']);
        $this->assertNull($data['activeRoute']);
        $this->assertFalse($data['resizeIframe']);
    }

    public function testMapSupportsOrderedRoutesBoundsAndIframeResize(): void
    {
        $routes = [
            [
                'id' => 0,
                'segments' => [[[50, 8], [51, 9]]],
            ],
        ];
        $crawler = $this->renderMap([
            'scroll' => 'true',
            'width' => '100%',
            'height' => '200px',
            'bounds' => [50, 8, 51, 9],
            'bounds_before_routes' => false,
            'bounds_padding' => [16, 16],
            'routes' => $routes,
            'active_route' => 0,
            'resize_iframe' => true,
        ]);
        $map = $crawler->filter('#map');
        $data = json_decode((string) $map->attr('data-runalyze-map'), true, flags: JSON_THROW_ON_ERROR);
        $this->assertTrue($data['scroll']);
        $this->assertSame([[50, 8], [51, 9]], $data['bounds']);
        $this->assertFalse($data['boundsBeforeRoutes']);
        $this->assertSame([16, 16], $data['boundsPadding']);
        $this->assertSame($routes, $data['routes']);
        $this->assertSame(0, $data['activeRoute']);
        $this->assertTrue($data['resizeIframe']);
        $this->assertSame('width: 100%;height: 200px;', $map->attr('style'));
    }

    public function testStringFalseDoesNotEnableScrollZoom(): void
    {
        $map = $this->renderMap([
            'scroll' => 'false',
        ])->filter('#map');
        $data = json_decode((string) $map->attr('data-runalyze-map'), true, flags: JSON_THROW_ON_ERROR);
        $this->assertFalse($data['scroll']);
    }
}

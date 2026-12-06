<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Twig;

use InvalidArgumentException;
use JsonException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Chart\ChartDefinition;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFilter;

#[Group('default')]
final class ChartTemplateTest extends TestCase
{
    public function testRendersDeclarativeDataWithoutExecutableMarkup(): void
    {
        $label = 'Weight "kg" <script>alert(1)</script>';
        $chart = new ChartDefinition(
            'weight',
            320,
            150,
            [],
            [[], [
                'position' => 'right',
            ]],
            [[
                'name' => $label,
                'axis' => 1,
                'data' => [[1000, 0.0], [2000, null]],
                'annotations' => [[
                    'x' => 1000,
                    'y' => 0.0,
                    'text' => $label,
                ]],
            ]],
            false,
            true
        );
        $data = $chart->templateData();
        $expected = [
            'xAxis' => [],
            'yAxes' => [[], [
                'position' => 'right',
            ]],
            'series' => [[
                'name' => $label,
                'axis' => 1,
                'data' => [[1000, 0.0], [2000, null]],
                'annotations' => [[
                    'x' => 1000,
                    'y' => 0.0,
                    'text' => $label,
                ]],
            ]],
            'showLegend' => false,
            'zoom' => true,
        ];
        $this->assertSame($expected, json_decode($data['specification'], true, 512, JSON_THROW_ON_ERROR));
        $this->assertStringContainsString('"xAxis":{}', $data['specification']);
        $this->assertStringContainsString('"yAxes":[{}', $data['specification']);

        $twig = new Environment(new FilesystemLoader(dirname(__DIR__, 3) . '/templates'), [
            'autoescape' => 'html',
            'strict_variables' => true,
        ]);
        $twig->addFilter(new TwigFilter('trans', static fn (string $label): string => $label));

        $html = $twig->render('_include/chart.html.twig', [
            'chart' => $data,
        ]);

        $this->assertStringContainsString('id="weight"', $html);
        $this->assertStringContainsString('width:320px;max-width:100%;height:150px;', $html);
        $this->assertStringContainsString('data-runalyze-chart-toolbar hidden', $html);
        $this->assertStringContainsString('data-runalyze-chart-action="save"', $html);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertSame(1, preg_match('/data-runalyze-chart="([^"]*)"/', $html, $matches));
        $this->assertSame($data['specification'], html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /**
     * @return iterable<string, array{string, int, int, list<array<string, mixed>>}>
     */
    public static function invalidDimensions(): iterable
    {
        yield 'missing id' => ['', 320, 150, [[]]];
        yield 'zero width' => ['chart', 0, 150, [[]]];
        yield 'negative height' => ['chart', 320, -1, [[]]];
        yield 'missing axis' => ['chart', 320, 150, []];
    }

    /**
     * @param list<array<string, mixed>> $axes
     */
    #[DataProvider('invalidDimensions')]
    public function testRejectsInvalidChartContainer(string $id, int $width, int $height, array $axes): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ChartDefinition($id, $width, $height, [], $axes, []);
    }

    public function testRejectsNonFiniteMeasurementsDuringSerialization(): void
    {
        $chart = new ChartDefinition('chart', 320, 150, [], [[]], [
            [
                'name' => 'Weight',
                'data' => [[1000, INF]],
            ],
        ]);

        $this->expectException(JsonException::class);

        $chart->templateData();
    }
}

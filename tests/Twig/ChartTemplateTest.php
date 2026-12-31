<?php

declare(strict_types=1);

namespace App\Tests\Twig;

use App\Component\Activity\Data\HrvSeries;
use App\Component\Chart\Activity\ActivityChart;
use App\Component\Chart\Activity\PoincareChartFactory;
use App\Component\Chart\ChartDefinition;
use InvalidArgumentException;
use JsonException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DomCrawler\Crawler;
use Twig\Environment;
use Twig\Error\RuntimeError;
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

        $twig = new Environment(new FilesystemLoader(dirname(__DIR__, 2) . '/templates'), [
            'autoescape' => 'html',
            'strict_variables' => true,
        ]);
        $twig->addFilter(new TwigFilter('trans', static fn (string $label): string => $label));

        $html = $twig->render('_include/chart.html.twig', [
            'chart' => $data,
        ]);

        $this->assertStringContainsString('id="weight"', $html);
        $this->assertStringContainsString('style="width:320px;max-width:100%;"', $html);
        $this->assertStringContainsString('width:320px;max-width:100%;height:150px;', $html);
        $this->assertStringContainsString('data-runalyze-chart-toolbar hidden', $html);
        $this->assertStringContainsString('data-runalyze-chart-action="save"', $html);
        $compactHtml = $twig->render('_include/chart.html.twig', [
            'chart' => $data,
            'full_width' => true,
            'show_toolbar' => false,
        ]);
        $this->assertStringNotContainsString('data-runalyze-chart-toolbar', $compactHtml);
        $this->assertStringContainsString('width:100%;max-width:100%;height:150px;', $compactHtml);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertSame(1, preg_match('/data-runalyze-chart="([^"]*)"/', $html, $matches));
        $this->assertSame($data['specification'], html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    public function testRendersAllPoincarePairsWithoutLegacyScripts(): void
    {
        $activityChart = new PoincareChartFactory(new \App\Tests\Fake\FakeTranslator())->create(42, new HrvSeries([
            HrvSeries::DATA => '500|510|500|520|800',
        ]));
        $data = $activityChart->templateData();
        $this->assertSame('hrvpoincare', $data['key']);
        $this->assertSame('hrvpoincare_42', $data['css_id']);
        $this->assertNotNull($data['chart']);
        $specification = json_decode($data['chart']['specification'], true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame([[500.0, 510.0], [510.0, 500.0], [500.0, 520.0]], $specification['series'][0]['data']);
        $this->assertSame('scatter', $specification['series'][0]['type']);
        $this->assertSame('R-R interval n', $specification['xAxis']['name']);
        $this->assertFalse($specification['showLegend']);
        $this->assertArrayNotHasKey('selection', $specification);
        $this->assertArrayNotHasKey('route', $specification);

        $twig = new Environment(new FilesystemLoader(dirname(__DIR__, 2) . '/templates'), [
            'autoescape' => 'html',
            'strict_variables' => true,
        ]);
        $twig->addFilter(new TwigFilter('trans', static fn (string $label): string => $label));

        $html = $twig->render('activity/training_view/plot.html.twig', $data);
        $this->assertStringContainsString('id="hrvpoincare_42"', $html);
        $this->assertStringContainsString('style="width:100%;max-width:100%;"', $html);
        $this->assertStringContainsString('style="width:100%;max-width:100%;height:', $html);
        $this->assertStringContainsString('data-runalyze-chart=', $html);
        $this->assertStringNotContainsString('RunalyzePlot.', $html);

        $empty = new PoincareChartFactory(new \App\Tests\Fake\FakeTranslator())->create(42, new HrvSeries([
            HrvSeries::DATA => [500, 700],
        ]))->templateData();
        $this->assertNull($empty['chart']);
        $this->assertStringContainsString('No plot available.', $twig->render('activity/training_view/plot.html.twig', $empty));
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

    public function testSumPlotTemplateRendersChartAndEscapesMissingDataError(): void
    {
        $twig = new Environment(new FilesystemLoader(dirname(__DIR__, 2) . '/templates'), [
            'autoescape' => 'html',
            'strict_variables' => true,
        ]);
        $twig->addFilter(new TwigFilter('trans', static fn (string $label): string => $label));

        $chart = new ChartDefinition('monthKM2025_42', 800, 500, [
            'type' => 'category',
            'categories' => ['Jan', 'Feb'],
        ], [[]], [[
            'name' => 'Training',
            'type' => 'bar',
            'stack' => 'activity-totals',
            'data' => [[0, 12.0], [1, 0.0]],
        ]]);
        $template = 'shared/athlete/plot_sum_data.html.twig';
        $data = [
            'navigation_menus' => [[
                'title' => 'Running <fast>',
                'links' => [
                    [
                        'label' => 'Running <fast>',
                        'url' => '/plot?type=month&y=2025',
                        'active' => true,
                    ],
                    [
                        'label' => 'Cycling',
                        'url' => '/plot?type=month&y=2024',
                        'active' => false,
                    ],
                ],
            ]],
            'title' => 'Monthly chart: 2025',
            'shows_target' => true,
            'chart' => $chart->templateData(),
        ];
        $html = $twig->render($template, $data);

        $menu = (new Crawler($html))->filter('.panel-menu details');
        $this->assertSame('Running <fast>', $menu->filter('summary')->text());
        $this->assertCount(1, $menu->filter('a[aria-current="page"]'));
        $this->assertSame(
            'Running <fast>',
            $menu->filter('li.active a[aria-current="page"][href="/plot?type=month&y=2025"]')->text()
        );
        $this->assertSame('Cycling', $menu->filter('a[href="/plot?type=month&y=2024"]:not([aria-current])')->text());
        $this->assertStringContainsString('<p class="info">Target is based on current marathon shape calculations.</p>', $html);
        $this->assertStringContainsString('id="monthKM2025_42"', $html);
        $this->assertStringContainsString('data-runalyze-chart=', $html);
        $this->assertStringNotContainsString('RunalyzePlot.', $html);
        $data['chart'] = null;
        $data['error'] = 'No data <script>';
        $data['shows_target'] = false;
        $html = $twig->render($template, $data);
        $this->assertStringContainsString('No data &lt;script&gt;', $html);
        $this->assertStringNotContainsString('Target is based on', $html);
        $this->assertStringNotContainsString('data-runalyze-chart=', $html);
    }

    public function testSpecificMissingPlotErrorIsEscaped(): void
    {
        $twig = new Environment(new FilesystemLoader(dirname(__DIR__, 2) . '/templates'), [
            'autoescape' => 'html',
            'strict_variables' => true,
        ]);
        $twig->addFilter(new TwigFilter('trans', static fn (string $label): string => $label));

        $chart = new ActivityChart('laps_manual', 'laps_manual_42', null, 'No laps <script>');
        $html = $twig->render('activity/training_view/plot.html.twig', $chart->templateData());

        $this->assertStringContainsString('No laps &lt;script&gt;', $html);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('data-runalyze-chart=', $html);
    }

    public function testActivityPlotTemplateRejectsLegacyScriptData(): void
    {
        $twig = new Environment(new FilesystemLoader(dirname(__DIR__, 2) . '/templates'), [
            'autoescape' => 'html',
            'strict_variables' => true,
        ]);
        $twig->addFilter(new TwigFilter('trans', static fn (string $label): string => $label));

        $this->expectException(RuntimeError::class);
        $this->expectExceptionMessageIsOrContains('Variable "chart" does not exist');

        $twig->render('activity/training_view/plot.html.twig', [
            'key' => 'legacy',
            'css_id' => 'legacy_42',
            'img_wait' => '',
            'width' => 320,
            'height' => 150,
            'js' => '<script>alert(1)</script>',
        ]);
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

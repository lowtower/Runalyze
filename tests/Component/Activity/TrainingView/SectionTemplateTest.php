<?php

declare(strict_types=1);

namespace App\Tests\Component\Activity\TrainingView;

use App\Component\Activity\Data\ActivityDetails;
use App\Component\Activity\TrainingView\Section\RowMessage;
use App\Component\Activity\TrainingView\Section\SectionMiscellaneousRow;
use App\Component\Activity\Weather\WeatherSource;
use App\Tests\Component\Activity\RendersApplicationTemplatesTrait;
use App\Tests\Fake\FakeContext;
use App\Tests\Fake\FakeTranslator;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Twig\Markup;

#[Group('requiresKernel')]
final class SectionTemplateTest extends KernelTestCase
{
    use RendersApplicationTemplatesTrait;

    /**
     * @param list<string> $urls
     * @param list<string> $titles
     */
    #[TestWith([true, ['#tabs-plot', '#tabs-zones', '#tabs'], ['<b>Plot</b>', 'Zones', 'All']])]
    #[TestWith([false, ['#tabs-plot', '#tabs-zones'], ['<b>Plot</b>', 'Zones']])]
    public function testMenuSelectsOneOrAllTabs(bool $showAll, array $urls, array $titles): void
    {
        $section = $this->section([
            'change_menu' => [
                'target' => 'tabs',
                'titles' => [
                    'plot' => '<b>Plot</b>',
                    'zones' => 'Zones',
                ],
                'show_all' => $showAll,
            ],
            'container_id' => 'tabs',
            'rows' => [
                [
                    'tab_id' => 'tabs-plot',
                    'hidden' => false,
                    'title' => 'Plot',
                    'data' => [
                        'kind' => 'fullwidth',
                        'map' => null,
                    ],
                ],
                [
                    'tab_id' => 'tabs-zones',
                    'hidden' => true,
                    'title' => 'Zones',
                    'data' => [
                        'kind' => 'fullwidth',
                        'map' => null,
                    ],
                ],
            ],
        ]);
        $links = $section->filter('nav > a[data-runalyze-section-tab="tabs"]');

        $this->assertCount(1, $section->filter('#tabs[data-runalyze-section-tab-container] > #tabs-plot[data-runalyze-section-tab-panel]:not([hidden])'));
        $this->assertCount(1, $section->filter('#tabs[data-runalyze-section-tab-container] > #tabs-zones[data-runalyze-section-tab-panel][hidden]'));
        $this->assertSame($urls, $links->extract(['href']));
        $this->assertCount(0, $links->filter('[target]'));
        $this->assertSame(['#tabs-plot'], $links->filter('[aria-current="true"]')->extract(['href']));
        $this->assertSame(array_map(static fn (string $url): string => substr($url, 1), $urls), $links->extract(['aria-controls']));
        $this->assertSame($titles, $links->each(static fn (Crawler $link): string => $link->text()));
    }

    #[TestWith(['glossary/hrv', 'a:not(.window):not([target])'])]
    #[TestWith(['https://example.test/', 'a[target="_blank"]:not(.window)'])]
    public function testHeaderLinksTheHelp(string $url, string $selector): void
    {
        $header = $this->section([
            'help_url' => $url,
        ])->filter('h2');

        $this->assertSame('Header & more Help', $header->text());
        $this->assertSame([$url], $header->filter($selector)->extract(['href']));
        $this->assertCount(0, $this->section([])->filter('h2 a, nav'));
    }

    /**
     * @param list<string> $expected
     */
    #[TestWith([14, ['1 2 3 4 5 6 7 8 9 10 11 12 13 14 Total']])]
    #[TestWith([15, ['1 2 3 4 5 6 7 8', '9 10 11 12 13 14 15 Total']])]
    public function testLongTablesAreShownInTwoHalves(int $rows, array $expected): void
    {
        $row = static fn (string $text): array => [
            'cells' => [[
                'content' => $text,
            ]],
        ];
        $tables = new Crawler('<body>' . $this->renderTemplate('activity/training_view/row.html.twig', [
            'caption' => 'Laps',
            'kind' => 'row',
            'info' => [
                'boxed_values' => [],
                'header_messages' => [],
                'footer_messages' => [],
                'table' => [
                    'header' => [[
                        'content' => 'Lap',
                    ]],
                    'bodies' => [
                        [
                            'rows' => array_map(static fn (int $number): array => $row((string) $number), range(1, $rows)),
                        ],
                        [
                            'rows' => [$row('Total')],
                        ],
                    ],
                ],
            ],
            'plot' => [
                'kind' => 'plot',
                'plot' => null,
            ],
        ]) . '</body>')->filter('table');

        $this->assertSame($expected, $tables->each(static fn (Crawler $table): string => implode(' ', $table->filter('tbody td')->each(static fn (Crawler $cell): string => $cell->text()))));
        $this->assertCount(count($expected), $tables->filter('thead'));
    }

    /**
     * @param array<string, string> $expected
     */
    #[TestWith([-40, 'text-error', [
        'x' => '30%',
        'width' => '20%',
    ]])]
    #[TestWith([100, 'text-success', [
        'x' => '50%',
        'width' => '50%',
    ]])]
    public function testDeviationIsABarFromTheMiddle(int $deviation, string $color, array $expected): void
    {
        $bar = $this->deviation($deviation)->filter('td > svg.' . $color . ' > rect');

        $this->assertSame($expected, [
            'x' => $bar->attr('x'),
            'width' => $bar->attr('width'),
        ]);
    }

    #[TestWith(['var(--color-zone-1)'])]
    #[TestWith(['#ffcc00'])]
    public function testZoneBarKeepsItsFillAndHasAContrastingOutline(string $color): void
    {
        $table = new Crawler($this->renderTemplate('activity/training_view/table_zones.html.twig', [
            'caption' => 'Heart rate',
            'header' => ['Zone', 'Share', 'Time', 'Distance'],
            'show_average' => false,
            'rows' => [[
                'zone' => 'Z1',
                'range' => '',
                'percentage' => 25,
                'color' => $color,
                'time' => '15:00',
                'distance' => '3 km',
            ]],
            'messages' => [],
        ]));
        $bar = $table->filter('tbody svg rect');

        $this->assertSame($color, $bar->attr('fill'));
        $this->assertSame('var(--color-outline)', $bar->attr('stroke'));
        $this->assertSame('25%', $bar->attr('width'));
    }

    public function testMissingDeviationHasNoBar(): void
    {
        $table = $this->deviation(null);

        $this->assertCount(1, $table->filter('tbody td'));
        $this->assertCount(0, $table->filter('svg'));
        $this->assertSame(['slower', 'faster'], $table->filter('thead [class*="sr-only"]')->each(static fn (Crawler $label): string => $label->text()));
    }

    public function testMessagesAreEscapedAndLinkToPages(): void
    {
        $messages = new Crawler('<body>' . $this->renderTemplate('activity/training_view/messages.html.twig', [
            'messages' => [
                RowMessage::info('More & <b>more</b>', 'activity/1/splits-info', 'big'),
                RowMessage::info(new Markup('VO<sub>2</sub>max', 'UTF-8'), 'activity/1/vo2max-info'),
                RowMessage::warning('Not corrected'),
            ],
        ]) . '</body>');

        $this->assertSame('More & <b>more</b>', $messages->filter('li > a:not(.window):not([data-size])[href="activity/1/splits-info"]')->text());
        $this->assertCount(1, $messages->filter('li > a:not(.window):not([data-size])[href="activity/1/vo2max-info"] > sub'));
        $this->assertSame('Not corrected', $messages->filter('li.text-warning')->text());
    }

    #[TestWith([WeatherSource::OpenMeteo->value, 12, 'https://open-meteo.com/', true])]
    #[TestWith([WeatherSource::MeteostatNet->value, 12, 'https://meteostat.net/', true])]
    #[TestWith([WeatherSource::OpenWeatherMap->value, 12, 'https://openweathermap.org/', true])]
    #[TestWith([WeatherSource::DatabaseCache->value, 12, null, true])]
    #[TestWith([WeatherSource::DarkSky->value, 12, null, true])]
    #[TestWith([255, 12, null, false])]
    #[TestWith([null, 12, null, false])]
    #[TestWith([WeatherSource::OpenMeteo->value, null, null, false])]
    public function testWeatherCreditIsVisibleNextToValues(?int $source, ?int $temperature, ?string $url, bool $hasCredit): void
    {
        $translator = new FakeTranslator();
        $activity = new ActivityDetails([
            ActivityDetails::TEMPERATURE => $temperature,
            ActivityDetails::WEATHER_SOURCE => $source,
        ], $translator);
        $context = FakeContext::withDefaultSport($activity);
        $data = new SectionMiscellaneousRow($context, false, $translator)->templateData();

        $this->assertCount($hasCredit ? 1 : 0, $data['info']['footer_messages']);
        $row = new Crawler($this->renderTemplate('activity/training_view/row.html.twig', $data + [
            'caption' => 'Weather',
        ]));
        $this->assertSame($hasCredit, str_contains($row->text(), 'Source of weather data:'));

        if ($url !== null) {
            $this->assertCount(1, $row->filter('a[href="' . $url . '"]'));
        }
    }

    public function testNotesAreEscapedAndKeepLineBreaks(): void
    {
        $notes = new Crawler('<body>' . $this->renderTemplate('activity/training_view/notes.html.twig', [
            'race_result' => null,
            'notes_label' => 'Notes:',
            'notes' => "<script>alert('x')</script>\nSecond line",
            'created' => null,
            'modified' => null,
        ]) . '</body>');

        $this->assertCount(0, $notes->filter('script'));
        $this->assertStringContainsString("<script>alert('x')</script>", $notes->text());
        $this->assertSame("<script>alert('x')</script>\nSecond line", $notes->filter('p')->text(normalizeWhitespace: false));
    }

    public function testFitDetailsLinkTheGlossary(): void
    {
        $details = new Crawler($this->renderTemplate('activity/training_view/fitdetails.html.twig', [
            'header' => 'FIT data',
            'rows' => [
                [
                    'desc' => 'VO2MAX avg:',
                    'glossary' => 'vo2max',
                    'value' => '50',
                ],
                [
                    'desc' => 'Creator:',
                    'value' => '<b>watch</b>',
                ],
            ],
        ]));

        $this->assertSame(['glossary/vo2max'], $details->filter('dt > a:not(.window)')->extract(['href']));
        $this->assertCount(0, $details->filter('b'));
    }

    private function deviation(?int $percentage): Crawler
    {
        return new Crawler($this->renderTemplate('activity/training_view/table.html.twig', [
            'header' => [[
                'content' => '',
                'range' => ['slower', 'faster'],
            ]],
            'bodies' => [[
                'rows' => [[
                    'cells' => [[
                        'deviation' => $percentage,
                    ]],
                ]],
            ]],
        ]));
    }

    /**
     * @param array<string, mixed> $data
     */
    private function section(array $data): Crawler
    {
        return new Crawler('<body>' . $this->renderTemplate('activity/training_view/section.html.twig', $data + [
            'header' => 'Header & more',
            'help_url' => '',
            'change_menu' => null,
            'container_id' => '',
            'rows' => [],
        ]) . '</body>');
    }
}

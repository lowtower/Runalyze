<?php

declare(strict_types=1);

namespace App\Tests\Component\Search;

use App\Component\Activity\Weather\WeatherSource;
use App\Component\Configuration\RunalyzeConfigurationList;
use App\Component\Dataset\DatasetKey;
use App\Component\Search\SearchResults;
use App\Tests\Component\Activity\RendersTemplatesTrait;
use App\Tests\Fake\FakeTranslator;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DomCrawler\Crawler;

#[Group('requiresSqlite')]
final class SearchResultsListTest extends TestCase
{
    use RendersTemplatesTrait;

    public function testWeatherFootnotesAreLimitedToTheCurrentPageAndAccount(): void
    {
        $db = DriverManager::getConnection([
            'driver' => 'pdo_sqlite',
            'memory' => true,
        ]);
        try {
            $db->executeStatement('CREATE TABLE custom_dataset (accountid INTEGER, keyid INTEGER, active INTEGER, privacy INTEGER, position INTEGER)');
            $db->executeStatement('CREATE TABLE custom_training (id INTEGER PRIMARY KEY, accountid INTEGER, sportid INTEGER, typeid INTEGER, time INTEGER, s INTEGER, use_vo2max INTEGER, is_track INTEGER, temperature REAL, weather_source INTEGER)');
            $db->executeStatement('INSERT INTO custom_dataset VALUES (1, ?, 1, 1, 0)', [DatasetKey::Temperature->value]);
            foreach ([
                [1, WeatherSource::MeteostatNet],
                [1, WeatherSource::MeteostatNet],
                [1, WeatherSource::OpenMeteo],
                [1, WeatherSource::OpenMeteo],
                [2, WeatherSource::OpenWeatherMap],
            ] as $index => [$accountId, $source]) {
                $db->executeStatement('INSERT INTO custom_training VALUES (?, ?, 0, 0, ?, 1800, 0, 0, 12, ?)', [$index + 1, $accountId, 1_767_052_800 + $index, $source->value]);
            }

            $translator = new FakeTranslator();
            foreach ([
                1 => 'https://open-meteo.com/',
                2 => 'https://meteostat.net/',
            ] as $page => $url) {
                $results = new SearchResults($db, new RunalyzeConfigurationList($translator), 1, 'custom_', [
                    'resultsPerPage' => 2,
                ], $translator, 1_767_052_900, $page)->templateData();
                $crawler = new Crawler($this->renderTemplate('search/results_list.html.twig', [
                    'results' => $results,
                ]));

                $this->assertSame(['[1]', '[1]'], $crawler->filter('sup[data-weather-footnote]')->each(static fn (Crawler $note): string => $note->text()));
                $this->assertCount(1, $crawler->filter('[data-weather-attribution] a[href="' . $url . '"]'));
                $this->assertCount(1, $crawler->filter('[data-weather-attribution] sup'));
                $this->assertCount(0, $crawler->filter('[data-weather-attribution] a[href="https://openweathermap.org/"]'));
            }
        } finally {
            $db->close();
        }
    }

    public function testColumnsWithTheSameHeadingShareItAndValuesAreLabelled(): void
    {
        $column = static fn (string $label, ?string $heading, string $role = 'value'): array => [
            'label' => $label,
            'heading' => $heading,
            'full_label' => $label,
            'role' => $role,
            'is_text' => false,
        ];
        $table = new Crawler($this->renderTemplate('search/results_list.html.twig', [
            'results' => [
                'columns' => [
                    0 => $column('Title', 'Title', 'title'),
                    1 => $column('Trend of VO2max', 'VO2max'),
                    2 => $column('Effective VO2max', null),
                    4 => $column('Cadence', 'Cad.'),
                ],
                'rows' => [[
                    'activityId' => 1,
                    'date' => '31.12.2026',
                    'cells' => ['<b>Run</b>', '+', '47.83', 'unused', ''],
                ]],
                'weatherAttribution' => null,
            ],
        ]));

        $this->assertSame(['Date', 'Title', 'VO2max', 'Cad.'], $table->filter('thead th')->each(static fn (Crawler $heading): string => $heading->text()));
        $this->assertSame(
            [null, null, 'Trend of VO2max', 'Cadence'],
            $table->filter('thead th')->each(static fn (Crawler $heading): ?string => $heading->attr('title'))
        );
        $this->assertSame('2', $table->filter('thead th')->eq(2)->attr('colspan'));
        $this->assertSame('31.12.2026', $table->filter('tbody th a[href="activity/1"]')->text());
        $this->assertSame(
            ['<b>Run</b>', 'Trend of VO2max +', 'Effective VO2max 47.83', 'Cadence'],
            $table->filter('tbody td')->each(static fn (Crawler $value): string => $value->text())
        );
    }

    public function testThereIsNoTableWithoutResults(): void
    {
        $html = $this->renderTemplate('search/results_list.html.twig', [
            'results' => [
                'columns' => [],
                'rows' => [],
                'weatherAttribution' => null,
            ],
        ]);

        $this->assertStringNotContainsString('<table', $html);
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\Component\Dataset;

use App\Component\Activity\ActivityTypeDetails;
use App\Component\Activity\Weather\WeatherSource;
use App\Component\Configuration\Parameter\WeekStart;
use App\Component\Configuration\RunalyzeConfigurationList;
use App\Component\Dataset\AbstractDatasetQuery;
use App\Component\Dataset\DataBrowserView;
use App\Component\Dataset\DatasetConfiguration;
use App\Component\Dataset\DatasetKey;
use App\Component\Dataset\DatasetMetadataProvider;
use App\Component\Sport\SportDetails;
use App\Tests\Component\Activity\RendersApplicationTemplatesTrait;
use App\Tests\Fake\FakeTranslator;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DomCrawler\Crawler;

#[Group('requiresKernel')]
final class DataBrowserWeatherAttributionTest extends KernelTestCase
{
    use RendersApplicationTemplatesTrait;

    public function testFullAndShortActivitiesAndSportSummariesUseMatchingFootnotes(): void
    {
        $translator = new FakeTranslator();
        $configuration = new RunalyzeConfigurationList($translator);
        $dataset = DatasetConfiguration::fromRows([
            [
                'keyid' => DatasetKey::Temperature->value,
                'active' => 1,
                'style' => '',
                'privacy' => 1,
            ],
        ], $translator, isShared: true);

        $start = 1_767_052_800;
        $query = $this->createStub(AbstractDatasetQuery::class);
        $query->method('getConfiguration')->willReturn($dataset);
        $query->method('fetchShortSportIds')->willReturn([]);
        $query->method('fetchShortTypeIds')->willReturnCallback(static fn (bool $short): array => $short ? [99] : []);
        $query->method('fetchActivitySports')->willReturn([]);
        $query->method('fetchActivities')->willReturn([
            $this->activity(1, 10, 0, $start + 100, WeatherSource::OpenMeteo),
            $this->activity(2, 10, 99, $start + 86400, WeatherSource::MeteostatNet),
            $this->activity(3, 20, 0, $start + 86400, WeatherSource::OpenWeatherMap),
        ]);
        $query->method('fetchSummaryForAllSport')->willReturn([
            [
                'sportid' => 10,
                'num' => 2,
                'temperature' => 12,
            ],
            [
                'sportid' => 20,
                'num' => 1,
                'temperature' => 12,
            ],
        ]);
        $metadata = $this->createStub(DatasetMetadataProvider::class);
        $metadata->method('sport')->willReturn(new SportDetails(name: 'Running', isOutside: true));
        $metadata->method('type')->willReturn(new ActivityTypeDetails());

        $browser = new DataBrowserView([
            'start' => $start,
            'end' => $start + 172799,
        ], $translator, $query, $metadata, $configuration->getDataBrowser(), new WeekStart($translator), $start, $configuration, '/athlete/example', isShared: true);

        $page = new Crawler($this->renderTemplate('dashboard/data_browser/index.html.twig', $browser->templateData()));
        $this->assertSame(['[1]', '[2]'], $page->filter('tr.training sup[data-weather-footnote]')->each(static fn (Crawler $note): string => $note->text()));
        $this->assertSame(['[1,3]', '[2]'], $page->filter('#data-browser-summary sup[data-weather-footnote]')->each(static fn (Crawler $note): string => $note->text()));
        $this->assertSame(['[1]', '[2]', '[3]'], $page->filter('[data-weather-attribution] sup')->each(static fn (Crawler $note): string => $note->text()));
        $this->assertCount(1, $page->filter('[data-weather-attribution] a[href="https://open-meteo.com/"]'));
        $this->assertCount(1, $page->filter('[data-weather-attribution] a[href="https://meteostat.net/"]'));
        $this->assertCount(1, $page->filter('[data-weather-attribution] a[href="https://openweathermap.org/"]'));
    }

    /**
     * @return array<string, int>
     */
    private function activity(int $id, int $sportId, int $typeId, int $time, WeatherSource $source): array
    {
        return [
            'id' => $id,
            'sportid' => $sportId,
            'typeid' => $typeId,
            'time' => $time,
            's' => 1800,
            'temperature' => 12,
            'weather_source' => $source->value,
            'is_public' => 1,
        ];
    }
}

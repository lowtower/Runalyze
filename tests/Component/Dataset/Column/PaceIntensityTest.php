<?php

declare(strict_types=1);

namespace App\Tests\Component\Dataset\Column;

use App\Component\Activity\Data\ActivityDetails;
use App\Component\Dataset\CellTemplate;
use App\Component\Dataset\Column\PaceIntensity;
use App\Component\Dataset\DatasetContext;
use App\Component\Dataset\DatasetMetadataProvider;
use App\Component\Sport\SportDetails;
use App\Component\Unit\PaceUnit;
use App\Tests\Component\Activity\RendersTemplatesTrait;
use App\Tests\Fake\FakeTranslator;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DomCrawler\Crawler;

#[Group('default')]
final class PaceIntensityTest extends TestCase
{
    use RendersTemplatesTrait;

    private const array HISTOGRAM = [
        0 => 100,
        230 => 100,
        290 => 200,
    ];

    private const array ZONES = [[
        'pace' => 240,
        'name' => 'Interval',
    ], [
        'pace' => 300,
    ]];

    public function testBarShowsTheShareOfEachZoneFromSlowToFast(): void
    {
        $bar = $this->bar($this->context());

        $this->assertSame("slower than 5:00\u{A0}min/km: 25 %; 5:00 - 4:00\u{A0}min/km: 50 %; Interval faster than 4:00\u{A0}min/km: 25 %", $bar->attr('aria-label'));
        $this->assertSame([
            'width: 25%; background: var(--color-base-300)',
            'width: 50%; background: var(--color-zone-3)',
            'width: 25%; background: var(--color-zone-5)',
        ], $bar->filter('span > span')->each(static fn (Crawler $zone): string => (string) $zone->attr('style')));
    }

    public function testNamesOfZonesAreEscapedInTheTooltip(): void
    {
        $bar = $this->bar($this->context([
            200 => 60,
        ], [[
            'pace' => 240,
            'name' => '<b>Fast</b>',
        ]]));

        $this->assertSame("&lt;b&gt;Fast&lt;/b&gt; faster than 4:00\u{A0}min/km: 100 %", $bar->attr('title'));
    }

    public function testCellIsEmptyWithoutZonesPaceDistanceSportOrActivity(): void
    {
        $column = new PaceIntensity(new FakeTranslator());

        $this->assertSame('', $column->contentFor($this->context(zones: [])));
        $this->assertSame('', $column->contentFor($this->context([])));
        $this->assertSame('', $column->contentFor($this->context(distance: 0.0)));
        $this->assertSame('', $column->contentFor($this->context(sportId: 0)));
        $this->assertSame('', $column->contentFor($this->context(activityId: 0)));
    }

    public function testExampleNeedsNeitherActivityNorZones(): void
    {
        $this->assertInstanceOf(CellTemplate::class, new PaceIntensity(new FakeTranslator())->exampleFor($this->context([], [], activityId: 0)));
    }

    private function bar(DatasetContext $context): Crawler
    {
        $cell = new PaceIntensity(new FakeTranslator())->contentFor($context);
        $this->assertInstanceOf(CellTemplate::class, $cell);

        return new Crawler($this->renderTemplate($cell->name, $cell->data))->filter('[role="img"]');
    }

    /**
     * @param array<int, int> $histogram
     * @param list<array{pace: int, name?: string}> $zones
     */
    private function context(array $histogram = self::HISTOGRAM, array $zones = self::ZONES, int $activityId = 42, int $sportId = 1, float $distance = 10.0): DatasetContext
    {
        $metadata = $this->createStub(DatasetMetadataProvider::class);
        $metadata->method('sport')->willReturn(new SportDetails(1, 'Running', paceUnit: PaceUnit::SecondsPerKilometer, paceZones: $zones));
        $metadata->method('paceHistogram')->willReturn($histogram);

        return new DatasetContext([
            'id' => $activityId,
            ActivityDetails::SPORTID => $sportId,
            ActivityDetails::DISTANCE => $distance,
        ], new FakeTranslator(), $metadata);
    }
}

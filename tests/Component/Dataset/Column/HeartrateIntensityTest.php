<?php

declare(strict_types=1);

namespace App\Tests\Component\Dataset\Column;

use App\Component\Activity\Data\ActivityDetails;
use App\Component\Dataset\CellTemplate;
use App\Component\Dataset\Column\HeartrateIntensity;
use App\Component\Dataset\DatasetContext;
use App\Component\Dataset\DatasetMetadataProvider;
use App\Component\Sport\SportDetails;
use App\Tests\Component\Activity\RendersTemplatesTrait;
use App\Tests\Fake\FakeTranslator;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DomCrawler\Crawler;

#[Group('default')]
final class HeartrateIntensityTest extends TestCase
{
    use RendersTemplatesTrait;

    private const array HISTOGRAM = [
        110 => 300,
        170 => 100,
    ];

    public function testBarShowsTheShareOfEachZone(): void
    {
        $bar = $this->bar($this->context(self::HISTOGRAM));

        $this->assertSame('101–120 bpm: 75 %; 161–180 bpm: 25 %', $bar->attr('aria-label'));
        $this->assertSame([
            'width: 75%; background: var(--color-zone-1)',
            'width: 25%; background: var(--color-zone-4)',
        ], $bar->filter('span > span')->each(static fn (Crawler $zone): string => (string) $zone->attr('style')));
    }

    public function testNamesOfZonesAreEscapedInTheTooltip(): void
    {
        $bar = $this->bar($this->context(self::HISTOGRAM, ['<b>Easy</b>:100']));

        $this->assertSame('<b>Easy</b>, 100–170 bpm: 100 %', $bar->attr('aria-label'));
        $this->assertSame('&lt;b&gt;Easy&lt;/b&gt;, 100–170 bpm: 100 %', $bar->attr('title'));
    }

    public function testCellIsEmptyWithoutHeartRateOrActivity(): void
    {
        $column = new HeartrateIntensity(new FakeTranslator());

        $this->assertSame('', $column->contentFor($this->context([])));
        $this->assertSame('', $column->contentFor($this->context(self::HISTOGRAM, activityId: 0)));
        $this->assertSame('', $column->contentFor($this->context(self::HISTOGRAM, maximalHeartRate: 0)));
    }

    public function testExampleNeedsNoActivity(): void
    {
        $this->assertInstanceOf(CellTemplate::class, new HeartrateIntensity(new FakeTranslator())->exampleFor($this->context([], activityId: 0)));
    }

    private function bar(DatasetContext $context): Crawler
    {
        $cell = new HeartrateIntensity(new FakeTranslator())->contentFor($context);
        $this->assertInstanceOf(CellTemplate::class, $cell);

        return new Crawler($this->renderTemplate($cell->name, $cell->data))->filter('[role="img"]');
    }

    /**
     * @param array<int, int> $histogram
     * @param list<string> $sportBounds
     */
    private function context(array $histogram, array $sportBounds = [], int $activityId = 42, int $maximalHeartRate = 200): DatasetContext
    {
        $metadata = $this->createStub(DatasetMetadataProvider::class);
        $metadata->method('sport')->willReturn(new SportDetails(1, 'Running', hrZoneBounds: $sportBounds));
        $metadata->method('heartRateHistogram')->willReturn($histogram);

        return new DatasetContext([
            'id' => $activityId,
            ActivityDetails::SPORTID => 1,
            ActivityDetails::MAX_HR_USER => $maximalHeartRate,
        ], new FakeTranslator(), $metadata);
    }
}

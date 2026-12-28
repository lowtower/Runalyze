<?php

declare(strict_types=1);

namespace App\Tests\Component\Activity\TrainingView\Table;

use App\Component\Activity\Round\Round;
use App\Component\Activity\Round\RoundCollection;
use App\Component\Activity\TrainingView\Table\SplitTable;
use App\Component\Activity\Value\SignedDifference;
use App\Component\Configuration\Parameter\DistanceUnitSystem;
use App\Component\Unit\PaceUnit;
use App\Tests\Component\Activity\RendersApplicationTemplatesTrait;
use App\Tests\Fake\FakeTranslator;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DomCrawler\Crawler;

#[Group('requiresKernel')]
final class SplitTableTest extends KernelTestCase
{
    use RendersApplicationTemplatesTrait;

    public function testTypedSpeedPreservesValuesInTemplateDataAndRenderedTwig(): void
    {
        $splits = new RoundCollection([
            new Round(1.0, 280, true),
            new Round(0.25, 60, false),
            new Round(1.0, 330, true),
        ]);
        $table = $this->createTable($splits, PaceUnit::KilometerPerHour);
        $table->setDemandedPace(300.0);

        $data = $table->templateData();
        $this->assertSame('12,9', $data['bodies'][0]['rows'][0]['cells'][3]['content']);
        $this->assertEquals(new SignedDifference(true, "+0,9\u{A0}km/h"), $data['bodies'][0]['rows'][0]['cells'][4]['content']);
        $this->assertSame("12,0\u{A0}km/h", $data['bodies'][1]['rows'][0]['cells'][1]['content']);
        $this->assertContains("12,9\u{A0}km/h", $this->cellTexts($this->renderTable($table)));
    }

    public function testExplicitDistanceUnitsApplyToSplitsAndCompetitionHalves(): void
    {
        $translator = new FakeTranslator();
        $metric = new DistanceUnitSystem($translator, DistanceUnitSystem::METRIC);
        $imperial = new DistanceUnitSystem($translator, DistanceUnitSystem::IMPERIAL);

        $splits = new RoundCollection([
            new Round(1.0, 300, true),
        ]);
        $metricTable = new SplitTable($splits, PaceUnit::SecondsPerKilometer, $translator, $metric);
        $imperialTable = new SplitTable($splits, PaceUnit::SecondsPerKilometer, $translator, $imperial);
        $halves = [
            [
                's' => 150.0,
                'km' => 0.5,
            ],
            [
                's' => 150.0,
                'km' => 0.5,
            ],
        ];
        $metricTable->setHalfsOfCompetition($halves);
        $imperialTable->setHalfsOfCompetition($halves);
        $metricData = $metricTable->templateData();
        $imperialData = $imperialTable->templateData();

        $this->assertStringEndsWith("\u{A0}km", $metricData['bodies'][0]['rows'][0]['cells'][1]['content']);
        $this->assertSame("0.62\u{A0}mi", $imperialData['bodies'][0]['rows'][0]['cells'][1]['content']);
        $this->assertSame("0.31\u{A0}mi", $imperialData['bodies'][1]['rows'][2]['cells'][1]['content']);
        $html = $this->renderTable($imperialTable);
        $this->assertContains("0.62\u{A0}mi", $this->cellTexts($html));
        $this->assertContains("0.31\u{A0}mi", $this->cellTexts($html));
        $this->assertEquals($metricData, $metricTable->templateData());
    }

    public function testThatEmptySplitsResultInAnEmptyTable(): void
    {
        $data = $this->createTable(new RoundCollection())->templateData();

        $this->assertCount(5, $data['header']);
        $this->assertSame('', $data['header'][0]['content']);

        $this->assertSame([], $data['bodies'][0]['rows']);
        $this->assertSame([], $data['bodies'][1]['rows']);
    }

    public function testThatRestingSplitsAreSeparatedFromActiveSplits(): void
    {
        $splits = new RoundCollection([
            new Round(1.0, 300, true),
            new Round(0.5, 60, false),
            new Round(1.0, 330, true),
        ]);

        $data = $this->createTable($splits)->templateData();

        $rows = $data['bodies'][0]['rows'];
        $this->assertSame(['1.', '2.'], array_map(static fn (array $row): string => $row['cells'][0]['content'], $rows));
        $this->assertSame([false, true], array_column($rows, 'is_separated'));
    }

    public function testThatDemandedPaceAndAverageAreAppendedAsSummaryRows(): void
    {
        $table = $this->createTable(new RoundCollection([
            new Round(1.0, 300, true),
        ]));
        $table->setDemandedPace(300.0);

        $data = $table->templateData();

        $rows = $data['bodies'][1]['rows'];
        $this->assertCount(2, $rows);

        $this->assertSame(3, $rows[0]['cells'][0]['colspan']);
        $this->assertStringEndsWith(': ', (string) $rows[0]['cells'][0]['content']);
        $this->assertNotSame('', $rows[0]['cells'][1]['content']);
        $this->assertSame('', $rows[0]['cells'][2]['content']);

        $this->assertSame(3, $rows[1]['cells'][0]['colspan']);
        $this->assertNotSame('', $rows[1]['cells'][1]['content']);
        $this->assertSame('', $rows[1]['cells'][2]['content']);
    }

    public function testThatHalfsOfCompetitionAreAppendedAsSummaryRows(): void
    {
        $table = $this->createTable(new RoundCollection([
            new Round(2.0, 630, true),
        ]));
        $table->setHalfsOfCompetition([
            [
                's' => 300.0,
                'km' => 1.0,
            ],
            [
                's' => 330.0,
                'km' => 1.0,
            ],
        ]);

        $data = $table->templateData();

        $rows = $data['bodies'][1]['rows'];
        $this->assertCount(4, $rows);

        $this->assertTrue($rows[1]['is_heading']);
        $this->assertSame(5, $rows[1]['cells'][0]['colspan']);
        $this->assertSame(['5:00', '5:30'], [$rows[2]['cells'][2]['content'], $rows[3]['cells'][2]['content']]);
    }

    public function testTimeOnlySplitsHaveNoDistanceOrPaceAndProduceBalancedHtml(): void
    {
        $table = $this->createTable(new RoundCollection([
            new Round(0.0, 60, true),
        ]));

        $data = $table->templateData();
        $cells = $data['bodies'][0]['rows'][0]['cells'];

        $this->assertSame('1.', $cells[0]['content']);
        $this->assertSame('', $cells[1]['content']);
        $this->assertSame('1:00', $cells[2]['content']);
        $this->assertSame('', $cells[3]['content']);
        $this->assertSame('', $cells[4]['content']);
        $this->assertSame([], $data['bodies'][1]['rows']);
        $html = $this->renderTable($table);
        $this->assertStringNotContainsString('</small>', $html);
        $this->assertSame(['1.', '', '1:00', '', ''], $this->cellTexts($html));
    }

    public function testTableUsesTheProvidedSettings(): void
    {
        $translator = new FakeTranslator();
        $splits = new RoundCollection([
            new Round(1.0, 300, true),
            new Round(1.0, 360, true),
        ]);
        $table = new SplitTable($splits, PaceUnit::SecondsPerKilometer, $translator, new DistanceUnitSystem($translator, DistanceUnitSystem::IMPERIAL));

        $data = $table->templateData();
        $this->assertSame("0.62\u{A0}mi", $data['bodies'][0]['rows'][0]['cells'][1]['content']);
        $this->assertEquals(new SignedDifference(true, '+0:30/km'), $data['bodies'][0]['rows'][0]['cells'][4]['content']);
        $this->assertEquals(new SignedDifference(false, '-0:30/km'), $data['bodies'][0]['rows'][1]['cells'][4]['content']);
        $this->assertSame('5:30/km', $data['bodies'][1]['rows'][0]['cells'][1]['content']);
        $this->assertContains("0.62\u{A0}mi", $this->cellTexts($this->renderTable($table)));
    }

    /**
     * @return list<string>
     */
    private function cellTexts(string $html): array
    {
        return new Crawler($html)->filter('tbody td')->each(static fn (Crawler $cell): string => $cell->text(normalizeWhitespace: false));
    }

    private function renderTable(SplitTable $table): string
    {
        return $this->renderTemplate('activity/training_view/table.html.twig', $table->templateData());
    }

    private function createTable(RoundCollection $splits, PaceUnit $paceUnit = PaceUnit::SecondsPerKilometer): SplitTable
    {
        $translator = new FakeTranslator();

        return new SplitTable($splits, $paceUnit, $translator, new DistanceUnitSystem($translator, DistanceUnitSystem::METRIC));
    }
}

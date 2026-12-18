<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\TrainingView\Table;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Table\SplitTable;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\DistanceUnitSystem;
use Runalyze\Metrics\Velocity\Unit\AbstractPaceUnit;
use Runalyze\Metrics\Velocity\Unit\KilometerPerHour;
use Runalyze\Metrics\Velocity\Unit\SecondsPerKilometer;
use Runalyze\Model\Activity\Splits\Entity;
use Runalyze\Model\Activity\Splits\Split;
use Runalyze\Tests\Fake\FakeTranslator;
use Runalyze\Tests\Fake\LegacyStateFixture;
use Runalyze\Translation\TranslatorRegistry;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

#[Group('default')]
final class SplitTableTest extends TestCase
{
    public function testTypedSpeedPreservesValuesInTemplateDataAndRenderedTwig(): void
    {
        $splits = new Entity([
            new Split(1.0, 280, true),
            new Split(0.25, 60, false),
            new Split(1.0, 330, true),
        ]);
        $table = $this->createTable($splits, new KilometerPerHour());
        $table->setDemandedPace(300.0);

        $data = $table->templateData();
        $this->assertSame('12,9<small>&nbsp;km/h</small>', $data['bodies'][0]['rows'][0]['cells'][3]['content']);
        $this->assertSame('<span class="plus">+0,9&nbsp;km/h</span>', $data['bodies'][0]['rows'][0]['cells'][4]['content']);
        $this->assertSame('12,0&nbsp;km/h', $data['bodies'][1]['rows'][0]['cells'][1]['content']);
        $this->assertStringContainsString('<td>12,9<small>&nbsp;km/h</small></td>', $this->renderTable($table));
    }

    public function testExplicitDistanceUnitsApplyToSplitsAndCompetitionHalves(): void
    {
        $translator = new FakeTranslator();
        $metric = new DistanceUnitSystem($translator, DistanceUnitSystem::METRIC);
        $imperial = new DistanceUnitSystem($translator, DistanceUnitSystem::IMPERIAL);

        $splits = new Entity([
            new Split(1.0, 300, true),
        ]);
        $metricTable = new SplitTable($splits, new SecondsPerKilometer(), $translator, $metric);
        $imperialTable = new SplitTable($splits, new SecondsPerKilometer(), $translator, $imperial);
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

        $this->assertStringEndsWith('&nbsp;km', $metricData['bodies'][0]['rows'][0]['cells'][1]['content']);
        $this->assertSame('0.62&nbsp;mi', $imperialData['bodies'][0]['rows'][0]['cells'][1]['content']);
        $this->assertSame('0.31&nbsp;mi', $imperialData['bodies'][1]['rows'][3]['cells'][1]['content']);
        $html = $this->renderTable($imperialTable);
        $this->assertStringContainsString('<td>0.62&nbsp;mi</td>', $html);
        $this->assertStringContainsString('<td>0.31&nbsp;mi</td>', $html);
        $this->assertSame($metricData, $metricTable->templateData());
    }

    public function testThatEmptySplitsResultInAnEmptyTable(): void
    {
        $data = $this->createTable(new Entity())->templateData();

        $this->assertSame('fullwidth zebra-style', $data['class']);
        $this->assertSame('', $data['wrapper_style']);
        $this->assertSame('', $data['warning']);

        $this->assertCount(5, $data['header']);
        $this->assertSame('', $data['header'][0]['content']);
        $this->assertSame('', $data['header'][0]['style']);

        $this->assertSame([], $data['bodies'][0]['rows']);
        $this->assertSame('top-spacer', $data['bodies'][1]['class']);
        $this->assertSame([], $data['bodies'][1]['rows']);
    }

    public function testThatRestingSplitsAreSeparatedFromActiveSplits(): void
    {
        $splits = new Entity([
            new Split(1.0, 300, true),
            new Split(0.5, 60, false),
            new Split(1.0, 330, true),
        ]);

        $data = $this->createTable($splits)->templateData();

        $rows = $data['bodies'][0]['rows'];
        $this->assertCount(4, $rows);

        $this->assertSame('r', $rows[0]['class']);
        $this->assertSame('c', $rows[0]['cells'][0]['class']);
        $this->assertSame('1.', $rows[0]['cells'][0]['content']);
        $this->assertCount(5, $rows[0]['cells']);

        $this->assertSame('space-line', $rows[1]['class']);
        $this->assertSame(5, $rows[1]['cells'][0]['colspan']);
        $this->assertSame('space-line zebra-corrector', $rows[2]['class']);

        $this->assertSame('2.', $rows[3]['cells'][0]['content']);
    }

    public function testThatDemandedPaceAndAverageAreAppendedAsSummaryRows(): void
    {
        $table = $this->createTable(new Entity([
            new Split(1.0, 300, true),
        ]));
        $table->setDemandedPace(300.0);

        $data = $table->templateData();

        $rows = $data['bodies'][1]['rows'];
        $this->assertCount(2, $rows);

        $this->assertSame('small r no-zebra', $rows[0]['class']);
        $this->assertSame(3, $rows[0]['cells'][0]['colspan']);
        $this->assertStringEndsWith(': ', (string) $rows[0]['cells'][0]['content']);
        $this->assertNotSame('', $rows[0]['cells'][1]['content']);
        $this->assertSame('', $rows[0]['cells'][2]['content']);

        $this->assertSame('small r no-zebra', $rows[1]['class']);
        $this->assertSame(3, $rows[1]['cells'][0]['colspan']);
        $this->assertNotSame('', $rows[1]['cells'][1]['content']);
        $this->assertSame('', $rows[1]['cells'][2]['content']);
    }

    public function testThatHalfsOfCompetitionAreAppendedAsSummaryRows(): void
    {
        $table = $this->createTable(new Entity([
            new Split(2.0, 630, true),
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
        $this->assertCount(5, $rows);

        $this->assertSame('small r no-zebra', $rows[0]['class']);

        $this->assertSame('no-zebra', $rows[1]['class']);
        $this->assertSame('&nbsp;', $rows[1]['cells'][0]['content']);

        $this->assertSame('b bottom-spacer no-zebra', $rows[2]['class']);
        $this->assertSame(5, $rows[2]['cells'][0]['colspan']);

        $this->assertSame('r', $rows[3]['class']);
        $this->assertCount(5, $rows[3]['cells']);
        $this->assertNotSame('', $rows[3]['cells'][3]['content']);

        $this->assertSame('r', $rows[4]['class']);
    }

    public function testTimeOnlySplitsHaveNoDistanceOrPaceAndProduceBalancedHtml(): void
    {
        $table = $this->createTable(new Entity([
            new Split(0.0, 60, true),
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
        $this->assertStringStartsWith('<table class="fullwidth zebra-style"><thead>', $html);
        $this->assertStringNotContainsString('</small>', $html);
        $this->assertStringContainsString('<td>1:00</td><td></td><td></td>', $html);
    }

    public function testExplicitTableDoesNotRequireRegisteredTranslator(): void
    {
        new LegacyStateFixture()->run(function (): void {
            $translator = new FakeTranslator();
            $splits = new Entity([
                new Split(1.0, 300, true),
                new Split(1.0, 360, true),
            ]);
            $table = new SplitTable($splits, new SecondsPerKilometer(), $translator, new DistanceUnitSystem($translator, DistanceUnitSystem::IMPERIAL));

            $this->assertFalse(TranslatorRegistry::has());
            $data = $table->templateData();
            $this->assertSame('0.62&nbsp;mi', $data['bodies'][0]['rows'][0]['cells'][1]['content']);
            $this->assertSame('<span class="plus">+0:30/km</span>', $data['bodies'][0]['rows'][0]['cells'][4]['content']);
            $this->assertSame('<span class="minus">-0:30/km</span>', $data['bodies'][0]['rows'][1]['cells'][4]['content']);
            $this->assertSame('5:30/km', $data['bodies'][1]['rows'][0]['cells'][1]['content']);
            $this->assertStringContainsString('<td>0.62&nbsp;mi</td>', $this->renderTable($table));
            $this->assertFalse(TranslatorRegistry::has());
        });
    }

    private function renderTable(SplitTable $table): string
    {
        $twig = new Environment(new FilesystemLoader(dirname(__DIR__, 6) . '/templates'), [
            'autoescape' => 'html',
            'strict_variables' => true,
        ]);

        return $twig->render('activity/training_view/table.html.twig', $table->templateData());
    }

    private function createTable(Entity $splits, AbstractPaceUnit $paceUnit = new SecondsPerKilometer()): SplitTable
    {
        $translator = new FakeTranslator();

        return new SplitTable($splits, $paceUnit, $translator, new DistanceUnitSystem($translator, DistanceUnitSystem::METRIC));
    }
}

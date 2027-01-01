<?php

declare(strict_types=1);

namespace App\Tests\Component\Dataset;

use App\Component\Activity\Data\ActivityDetails;
use App\Component\Dataset\DatasetConfiguration;
use App\Component\Dataset\DatasetContext;
use App\Component\Dataset\DatasetKey;
use App\Component\Dataset\DatasetMetadataProvider;
use App\Component\Dataset\DatasetTable;
use App\Component\Sport\InternalSport;
use App\Component\Sport\SportDetails;
use App\Tests\Fake\FakeTranslator;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('default')]
final class DatasetTableTest extends TestCase
{
    public function testSportAndTitleAreFirstTheMenuIsLastAndOthersKeepTheirOrder(): void
    {
        $table = $this->table([DatasetKey::Setting, DatasetKey::Trimp, DatasetKey::Title, DatasetKey::Distance, DatasetKey::Sport]);
        $table->cells($this->context());

        $this->assertSame(
            [['Sport', 'sport'], ['Title', 'title'], ['TRIMP', 'value'], ['Distance', 'value'], ['Setting', 'menu']],
            array_map(static fn (array $column): array => [$column['label'], $column['role']], array_values($table->columns()))
        );
    }

    public function testColumnsWithoutAnyValueAreLeftOut(): void
    {
        $table = $this->table([DatasetKey::Energy, DatasetKey::Distance, DatasetKey::Elevation]);
        $table->cells($this->context());
        $cells = $table->cells($this->context([
            'kcal' => 0,
            'elevation' => 20,
        ]));
        $columns = $table->columns();

        $this->assertSame([1, 2], array_keys($columns));
        $this->assertSame(['Distance', 'Elevation'], array_column($columns, 'label'));
        $this->assertCount(3, $cells);
    }

    public function testAbbreviatedHeadingsHaveAFullName(): void
    {
        $table = $this->table([DatasetKey::Trimp, DatasetKey::RPE, DatasetKey::Swolf, DatasetKey::Elevation]);
        $table->cells($this->context([
            'rpe' => 7,
            'swolf' => 40,
            'elevation' => 20,
        ]));
        $columns = $table->columns();

        $this->assertSame(['TRIMP', 'RPE', 'Swolf', 'Elev.'], array_column($columns, 'heading'));
        $this->assertSame(
            ['Training impulse', 'Rating of perceived exertion', 'Strokes plus seconds per pool length', 'Elevation'],
            array_column($columns, 'full_label')
        );
    }

    public function testThereAreNoColumnsWithoutRows(): void
    {
        $this->assertSame([], $this->table([DatasetKey::Distance])->columns());
    }

    public function testTrendOfVO2maxIsNextToTheValueAndSharesItsHeading(): void
    {
        $table = $this->table([DatasetKey::VO2maxIcon, DatasetKey::Distance, DatasetKey::VO2maxValue]);
        $table->cells($this->context([
            'vo2max' => 50,
            'use_vo2max' => 1,
        ]));
        $columns = array_values($table->columns());

        $this->assertSame(['Distance', 'Effective VO2max icon', 'Effective VO2max'], array_column($columns, 'label'));
        $this->assertSame(['Distance', 'Effective VO2max', 'Effective VO2max'], array_column($columns, 'full_label'));
        $this->assertSame(['Distance', 'VO<sub>2</sub>max', null], array_map(
            static fn (array $column): ?string => $column['heading'] === null ? null : (string) $column['heading'],
            $columns
        ));
    }

    /**
     * @param list<DatasetKey> $keys
     */
    private function table(array $keys): DatasetTable
    {
        return new DatasetTable(new DatasetConfiguration(array_fill_keys(array_column($keys, 'value'), [
            'active' => true,
            'privacy' => true,
        ])), new FakeTranslator());
    }

    /**
     * @param array<string, mixed> $data
     */
    private function context(array $data = []): DatasetContext
    {
        $metadata = $this->createStub(DatasetMetadataProvider::class);
        $metadata->method('sport')
            ->willReturn(new SportDetails(id: 1, internalSport: InternalSport::Running));

        return new DatasetContext(new ActivityDetails([
            'id' => 1,
            'sportid' => 1,
            'title' => 'Long run',
            'distance' => 10,
            's' => 3000,
            'trimp' => 50,
            ...$data,
        ], new FakeTranslator()), new FakeTranslator(), $metadata);
    }
}

<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Dataset;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetKey;
use Runalyze\Bundle\CoreBundle\Component\Dataset\SummaryMode;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class DatasetKeyTest extends TestCase
{
    private const array KEYS_WITHOUT_FIELDS = [
        DatasetKey::Pace,
        DatasetKey::Route,
        DatasetKey::Tags,
        DatasetKey::CompleteEquipment,
        DatasetKey::MainEquipment,
        DatasetKey::RaceResult,
        DatasetKey::OpenTab,
    ];

    private const array JOINED_KEYS = [
        DatasetKey::Route,
        DatasetKey::Tags,
        DatasetKey::CompleteEquipment,
        DatasetKey::MainEquipment,
        DatasetKey::RaceResult,
    ];

    #[DataProvider('keys')]
    public function testColumnMatchesTheKey(DatasetKey $key): void
    {
        $column = $key->column(new FakeTranslator());

        $this->assertStringEndsWith('\\Column\\' . $key->name, $column::class);
        $this->assertNotSame('', $column->label());
        $this->assertStringNotContainsString('<', $column->label());
        $this->assertStringNotContainsString('<', $column->cssClass() . $column->defaultCssStyle());
    }

    #[DataProvider('keys')]
    public function testShortLabelIsNotLongerThanTheLabelAndDescriptionAddsInformation(DatasetKey $key): void
    {
        $column = $key->column(new FakeTranslator());

        $this->assertLessThanOrEqual(mb_strlen($column->label()), mb_strlen(strip_tags((string) $column->shortLabel())));
        $this->assertNotSame($column->label(), $column->description());
    }

    #[DataProvider('keys')]
    public function testColumnsWithoutFieldsAreCalculatedOrJoined(DatasetKey $key): void
    {
        $this->assertSame(in_array($key, self::KEYS_WITHOUT_FIELDS, true), $key->column(new FakeTranslator())->fields() === []);
    }

    #[DataProvider('keys')]
    public function testOnlyJoinedColumnsDeclareAJoinWithTheTablePrefix(DatasetKey $key): void
    {
        $definition = $key->column(new FakeTranslator())->joinDefinition('custom_');

        if (! in_array($key, self::JOINED_KEYS, true)) {
            $this->assertNull($definition);

            return;
        }

        $this->assertNotNull($definition);
        $this->assertNotSame('', $definition['alias']);
        $this->assertStringContainsString('LEFT JOIN `custom_', $definition['join']);
        $this->assertNotSame('', $definition['field']);
    }

    #[DataProvider('keys')]
    public function testSummaryQueriesCoverTheFieldsOfColumnsWithASummary(DatasetKey $key): void
    {
        $column = $key->column(new FakeTranslator());

        $expectedFields = match ($column->summaryMode()) {
            null => [],
            SummaryMode::VO2max => ['vo2max'],
            default => $column->fields(),
        };
        $this->assertSame($expectedFields, array_keys($column->summaryQueries(false)));
    }

    /**
     * @return iterable<string, array{DatasetKey}>
     */
    public static function keys(): iterable
    {
        foreach (DatasetKey::cases() as $key) {
            yield $key->name => [$key];
        }
    }

    public function testVO2maxColumnsReadBothFieldsAndSummarizeTheConfiguredOne(): void
    {
        foreach ([DatasetKey::VO2maxIcon, DatasetKey::VO2maxValue] as $key) {
            $column = $key->column(new FakeTranslator());

            $this->assertSame(['vo2max', 'vo2max_with_elevation'], $column->fields());
            $this->assertSame(['vo2max_with_elevation'], array_keys($column->summaryQueries(true)));
        }
    }

    public function testMenuColumnsHaveNoPrivacyOption(): void
    {
        $keys = array_values(array_filter(
            DatasetKey::cases(),
            static fn (DatasetKey $key): bool => ! $key->column(new FakeTranslator())->hasPrivacyOption()
        ));

        $this->assertSame([DatasetKey::Setting, DatasetKey::Tools, DatasetKey::OpenTab], $keys);
    }

    public function testOnlyTheDaytimeIsPrivateByDefault(): void
    {
        $keys = array_values(array_filter(
            DatasetKey::cases(),
            static fn (DatasetKey $key): bool => ! $key->column(new FakeTranslator())->isPublicByDefault()
        ));

        $this->assertSame([DatasetKey::Daytime], $keys);
    }
}

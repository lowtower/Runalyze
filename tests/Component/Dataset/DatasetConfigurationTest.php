<?php

declare(strict_types=1);

namespace App\Tests\Component\Dataset;

use App\Component\Dataset\DatasetConfiguration;
use App\Component\Dataset\DatasetKey;
use App\Tests\Fake\FakeTranslator;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('default')]
final class DatasetConfigurationTest extends TestCase
{
    public function testDefaultConfigurationIsRecognizedAsDefault(): void
    {
        $configuration = DatasetConfiguration::fromRows([], new FakeTranslator());

        $this->assertTrue($configuration->isDefault());
    }

    public function testDefaultConfigurationContainsEveryColumnOnce(): void
    {
        $keys = DatasetConfiguration::fromRows([], new FakeTranslator())->allKeys();

        $this->assertCount(count(DatasetKey::cases()), $keys);
        foreach (DatasetKey::cases() as $key) {
            $this->assertContains($key, $keys);
        }
    }

    public function testRowsOfRemovedColumnsAreIgnored(): void
    {
        $row = [
            'active' => 1,
            'style' => '',
            'privacy' => 1,
        ];
        $configuration = DatasetConfiguration::fromRows([
            [
                'keyid' => 18,
                ...$row,
            ],
            [
                'keyid' => '5',
                ...$row,
            ],
        ], new FakeTranslator());

        $this->assertSame([DatasetKey::Distance], $configuration->activeKeys());
    }

    public function testOnlyTheMostImportantColumnsAreActiveByDefault(): void
    {
        $this->assertSame([
            DatasetKey::Setting,
            DatasetKey::Sport,
            DatasetKey::Title,
            DatasetKey::Distance,
            DatasetKey::Duration,
            DatasetKey::Pace,
            DatasetKey::Elevation,
            DatasetKey::Energy,
            DatasetKey::HeartrateAverage,
            DatasetKey::VO2maxIcon,
            DatasetKey::VO2maxValue,
            DatasetKey::Trimp,
        ], DatasetConfiguration::fromRows([], new FakeTranslator())->activeKeys());
    }
}

<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Dataset;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetConfiguration;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetKey;
use Runalyze\Tests\Fake\FakeTranslator;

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
}

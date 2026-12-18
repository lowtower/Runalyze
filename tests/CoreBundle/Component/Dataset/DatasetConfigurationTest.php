<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Dataset;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetConfiguration;
use Runalyze\Dataset\Keys;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class DatasetConfigurationTest extends TestCase
{
    public function testDefaultConfigurationIsRecognizedAsDefault(): void
    {
        $configuration = DatasetConfiguration::fromRows([], new FakeTranslator());

        $this->assertTrue($configuration->isDefault());
    }

    public function testThatAllKeysFromEnumAppearInDefaultConfiguration(): void
    {
        $allKeys = DatasetConfiguration::fromRows([], new FakeTranslator())->allKeys();

        foreach (Keys::getEnum() as $key) {
            $this->assertContains($key, $allKeys, 'Key ' . $key . ' is missing in default dataset config.');
        }
    }

    public function testThatAllKeysFromDefaultConfigurationAreValid(): void
    {
        $configuration = DatasetConfiguration::fromRows([], new FakeTranslator());

        foreach ($configuration->allKeys() as $key) {
            $this->assertTrue(Keys::isValidValue($key), 'Key ' . $key . ' is invalid.');
        }
    }
}

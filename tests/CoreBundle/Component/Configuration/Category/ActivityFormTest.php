<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Configuration\Category;

use Runalyze\Bundle\CoreBundle\Component\Configuration\Category\ActivityForm;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class ActivityFormTest extends \PHPUnit\Framework\TestCase
{
    public function testLegacyCategoryReceivesConfiguredValues(): void
    {
        $config = new ActivityForm([
            'TRAINING_LOAD_WEATHER' => 'false',
        ]);

        $legacy = $config->getLegacyCategory();

        $this->assertFalse($legacy->loadWeather());
        $this->assertTrue($legacy->correctElevation());
    }

    public function testAutomaticPauseDetectionIsEnabledByDefault(): void
    {
        $config = new ActivityForm();

        $this->assertTrue($config->isAutomaticPauseDetectionActivated());
    }

    public function testAutomaticPauseDetectionCanBeDisabled(): void
    {
        $config = new ActivityForm([
            'DETECT_PAUSES' => 'false',
        ]);

        $this->assertFalse($config->isAutomaticPauseDetectionActivated());
    }

    public function testFieldVisibilityCanBeUpdated(): void
    {
        $config = new ActivityForm();

        $this->assertFalse($config->fieldSetIsCollapsed('SPORT'));
        $this->assertTrue($config->fieldSetIsCollapsed('NOTES'));

        $config->updateFieldVisibility('SPORT', 'false');
        $config->updateFieldVisibility('NOTES', 'true');

        $this->assertTrue($config->fieldSetIsCollapsed('SPORT'));
        $this->assertFalse($config->fieldSetIsCollapsed('NOTES'));
    }

    public function testRetiredGarminPreferenceRemainsRegisteredForHistoricalValues(): void
    {
        $value = '2013-02-28T08:29:54Z';
        $config = new ActivityForm([
            'GARMIN_IGNORE_IDS' => $value,
        ]);

        $this->assertSame($value, $config->get('GARMIN_IGNORE_IDS'));
        $this->assertContains('GARMIN_IGNORE_IDS', $config->getLegacyCategory()->keys());
    }
}

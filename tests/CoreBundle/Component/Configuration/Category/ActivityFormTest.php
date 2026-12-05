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

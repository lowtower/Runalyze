<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Configuration;

use ReflectionProperty;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Tests\Fake\FakeTranslator;
use Runalyze\Translation\TranslatorRegistry;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class RunalyzeConfigurationListTest extends \PHPUnit\Framework\TestCase
{
    public function testConstructorLoadsDefaultConfiguration(): void
    {
        $config = new RunalyzeConfigurationList(new FakeTranslator());

        $this->assertSame('metric', $config->get('general.DISTANCE_UNIT_SYSTEM'));
        $this->assertSame('kg', $config->get('general.WEIGHT_UNIT'));
    }

    public function testConfigurationAndLegacyCategoryAccessWithoutRegisteredTranslator(): void
    {
        $property = new ReflectionProperty(TranslatorRegistry::class, 'translator');
        $originalTranslator = $property->getValue();
        $property->setValue(null, null);

        try {
            $config = new RunalyzeConfigurationList(new FakeTranslator(), [
                'activity-form.TRAINING_LOAD_WEATHER' => 'false',
                'activity-view.ELEVATION_TRESHOLD' => '7',
                'general.DISTANCE_UNIT_SYSTEM' => 'imperial',
            ]);

            $this->assertFalse($config->getActivityForm()->isAutomaticWeatherForecastActivated());
            $this->assertFalse($config->getActivityForm()->getLegacyCategory()->loadWeather());
            $this->assertSame(7, $config->getActivityView()->getElevationCalculationThreshold());
            $this->assertSame('imperial', $config->get('general.DISTANCE_UNIT_SYSTEM'));
            $this->assertFalse(TranslatorRegistry::has());
        } finally {
            $property->setValue(null, $originalTranslator);
        }
    }

    public function testThatAllCategoriesAreAccessible(): void
    {
        $config = new RunalyzeConfigurationList(new FakeTranslator());

        $this->assertIsObject($config->getActivityForm());
        $this->assertIsObject($config->getActivityView());
        $this->assertIsObject($config->getBasicEndurance());
        $this->assertIsObject($config->getData());
        $this->assertIsObject($config->getDataBrowser());
        $this->assertIsObject($config->getDesign());
        $this->assertIsObject($config->getGeneral());
        $this->assertIsObject($config->getPrivacy());
        $this->assertIsObject($config->getTrimp());
        $this->assertIsFloat($config->getVO2maxCorrectionFactor());
    }

    public function testThatUnitSystemIsPersistent(): void
    {
        $config = new RunalyzeConfigurationList(new FakeTranslator());

        $this->assertSame($config->getUnitSystem(), $config->getUnitSystem());
    }

    public function testSetPropagatesUpdateIntoAlreadyCachedCategoryObject(): void
    {
        $config = new RunalyzeConfigurationList(new FakeTranslator());

        $privacy = $config->getPrivacy();
        $this->assertFalse($privacy->isListPublic(), 'default value must be false before the update');

        $config->set('privacy.TRAINING_LIST_PUBLIC', 'true');

        $this->assertTrue($privacy->isListPublic(), 'the previously-cached Privacy instance must reflect the update in place');
        $this->assertSame($privacy, $config->getPrivacy(), 'getPrivacy() must still return the very same cached instance');
    }

    public function testSetDoesNotAffectDifferentCachedCategory(): void
    {
        $config = new RunalyzeConfigurationList(new FakeTranslator());

        $privacy = $config->getPrivacy();
        $this->assertFalse($privacy->isListPublic());

        $config->set('not-a-real-category.SOME_KEY', 'irrelevant');

        $this->assertFalse($privacy->isListPublic(), 'an update to an unrelated/uncached category prefix must not leak into Privacy');
    }
}

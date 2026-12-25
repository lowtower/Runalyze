<?php

declare(strict_types=1);

namespace Runalyze\Configuration\Category;

use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\ActivityCreationMode;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\DatabaseOrder;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class ActivityFormTest extends \PHPUnit\Framework\TestCase
{
    protected ActivityForm $object;

    protected function setUp(): void
    {
        $this->object = new ActivityForm(new \Runalyze\Tests\Fake\FakeTranslator());
    }

    public function testCreationModeReturnsConfiguredParameterWithDefaultValue(): void
    {
        $this->assertSame(ActivityCreationMode::UPLOAD, $this->object->creationMode()->value());
        $this->assertTrue($this->object->creationMode()->usesUpload());
    }

    public function testOrderSportsReturnsConfiguredParameterWithDefaultValue(): void
    {
        $this->assertSame(DatabaseOrder::ASC, $this->object->orderSports()->value());
    }

    public function testOrderTypesReturnsConfiguredParameterWithDefaultValue(): void
    {
        $this->assertSame(DatabaseOrder::ASC, $this->object->orderTypes()->value());
    }

    public function testOrderEquipmentReturnsConfiguredParameterWithDefaultValue(): void
    {
        $this->assertSame(DatabaseOrder::ASC, $this->object->orderEquipment()->value());
    }

    public function testKeysReturnsAllRegisteredHandlesInDeclarationOrder(): void
    {
        $this->assertSame([
            'FORMULAR_SHOW_SPORT',
            'FORMULAR_SHOW_GENERAL',
            'FORMULAR_SHOW_DISTANCE',
            'FORMULAR_SHOW_SPLITS',
            'FORMULAR_SHOW_WEATHER',
            'FORMULAR_SHOW_OTHER',
            'FORMULAR_SHOW_NOTES',
            'FORMULAR_SHOW_PUBLIC',
            'FORMULAR_SHOW_ELEVATION',
            'FORMULAR_SHOW_GPS',
            'TRAINING_CREATE_MODE',
            'TRAINING_DO_ELEVATION',
            'TRAINING_LOAD_WEATHER',
            'PLZ',
            'COMPUTE_KCAL',
            'TRAINING_SORT_SPORTS',
            'TRAINING_SORT_TYPES',
            'TRAINING_SORT_SHOES',
            'GARMIN_IGNORE_IDS',
            'DETECT_PAUSES',
            'IMPORT_MAX_HR_USER',
        ], $this->object->keys());
    }
}

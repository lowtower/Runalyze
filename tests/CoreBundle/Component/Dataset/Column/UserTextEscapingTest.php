<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Dataset\Column;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityTypeDetails;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\ActivityDetails;
use Runalyze\Bundle\CoreBundle\Component\Activity\EquipmentDetails;
use Runalyze\Bundle\CoreBundle\Component\Activity\TagDetails;
use Runalyze\Bundle\CoreBundle\Component\Dataset\Column\AbstractEquipment;
use Runalyze\Bundle\CoreBundle\Component\Dataset\Column\Route;
use Runalyze\Bundle\CoreBundle\Component\Dataset\Column\Tags;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetKey;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetMetadataProvider;
use Runalyze\Bundle\CoreBundle\Component\Sport\SportDetails;
use Runalyze\Bundle\CoreBundle\Tests\Component\Activity\RendersTemplatesTrait;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class UserTextEscapingTest extends TestCase
{
    use RendersTemplatesTrait;

    private const string TEXT = '<img src=x>';

    #[DataProvider('columnsWithUserText')]
    public function testColumnEscapesUserText(DatasetKey $key, bool $isShared): void
    {
        $html = $this->renderCell($key->column(new FakeTranslator())->contentFor($this->context($isShared)));

        $this->assertStringContainsString('&lt;img src=x&gt;', $html);
        $this->assertStringNotContainsString('<img', $html);
    }

    /**
     * @return iterable<string, array{DatasetKey, bool}>
     */
    public static function columnsWithUserText(): iterable
    {
        foreach ([
            'title' => DatasetKey::Title,
            'training partner' => DatasetKey::TrainingPartner,
            'route' => DatasetKey::Route,
            'tags' => DatasetKey::Tags,
            'activity type' => DatasetKey::Type,
            'main equipment' => DatasetKey::MainEquipment,
            'complete equipment' => DatasetKey::CompleteEquipment,
        ] as $name => $key) {
            yield $name => [$key, false];
            yield $name . ' in a shared list' => [$key, true];
        }
    }

    private function context(bool $isShared): DatasetContext
    {
        $metadata = $this->createStub(DatasetMetadataProvider::class);
        $metadata->method('sport')->willReturn(new SportDetails(id: 1, mainEquipmentTypeId: 3));
        $metadata->method('type')->willReturn(new ActivityTypeDetails(id: 2, abbreviation: self::TEXT));
        $metadata->method('equipment')->willReturn(new EquipmentDetails(id: 4, name: self::TEXT, typeId: 3));
        $metadata->method('tag')->willReturn(new TagDetails(id: 5, name: self::TEXT));

        return new DatasetContext([
            'id' => 9,
            ActivityDetails::SPORTID => 1,
            ActivityDetails::TYPEID => 2,
            ActivityDetails::TITLE => self::TEXT,
            ActivityDetails::PARTNER => self::TEXT,
            Route::ROUTE_NAME_KEY => self::TEXT,
            Tags::CONCAT_TAGIDS_KEY => '5',
            AbstractEquipment::CONCAT_EQUIPMENT_KEY => '4',
        ], new FakeTranslator(), $metadata, isShared: $isShared);
    }
}

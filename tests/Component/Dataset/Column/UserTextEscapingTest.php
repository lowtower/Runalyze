<?php

declare(strict_types=1);

namespace App\Tests\Component\Dataset\Column;

use App\Component\Activity\ActivityTypeDetails;
use App\Component\Activity\Data\ActivityDetails;
use App\Component\Activity\EquipmentDetails;
use App\Component\Activity\TagDetails;
use App\Component\Dataset\Column\AbstractEquipment;
use App\Component\Dataset\Column\Route;
use App\Component\Dataset\Column\Tags;
use App\Component\Dataset\DatasetContext;
use App\Component\Dataset\DatasetKey;
use App\Component\Dataset\DatasetMetadataProvider;
use App\Component\Sport\SportDetails;
use App\Tests\Component\Activity\RendersTemplatesTrait;
use App\Tests\Fake\FakeTranslator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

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

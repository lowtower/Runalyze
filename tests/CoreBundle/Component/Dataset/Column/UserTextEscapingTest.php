<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Dataset\Column;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Dataset\Column\AbstractEquipment;
use Runalyze\Bundle\CoreBundle\Component\Dataset\Column\Route;
use Runalyze\Bundle\CoreBundle\Component\Dataset\Column\Tags;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetKey;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetMetadataProvider;
use Runalyze\Model\Activity\Entity as ActivityEntity;
use Runalyze\Model\Equipment\Entity as EquipmentEntity;
use Runalyze\Model\Sport\Entity as SportEntity;
use Runalyze\Model\Tag\Entity as TagEntity;
use Runalyze\Model\Type\Entity as TypeEntity;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class UserTextEscapingTest extends TestCase
{
    private const string TEXT = '<img src=x>';

    #[DataProvider('columnsWithUserText')]
    public function testColumnEscapesUserText(DatasetKey $key, bool $isShared): void
    {
        $html = $key->column(new FakeTranslator())->stringFor($this->context($isShared));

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
        $metadata->method('sport')->willReturn(new SportEntity([
            'id' => 1,
            SportEntity::MAIN_EQUIPMENTTYPEID => 3,
        ]));
        $metadata->method('type')->willReturn(new TypeEntity([
            'id' => 2,
            TypeEntity::ABBREVIATION => self::TEXT,
        ]));
        $metadata->method('equipment')->willReturn(new EquipmentEntity([
            'id' => 4,
            EquipmentEntity::NAME => self::TEXT,
            EquipmentEntity::TYPEID => 3,
        ]));
        $metadata->method('tag')->willReturn(new TagEntity([
            'id' => 5,
            TagEntity::TAG => self::TEXT,
        ]));

        return new DatasetContext([
            'id' => 9,
            ActivityEntity::SPORTID => 1,
            ActivityEntity::TYPEID => 2,
            ActivityEntity::TITLE => self::TEXT,
            ActivityEntity::PARTNER => self::TEXT,
            Route::ROUTE_NAME_KEY => self::TEXT,
            Tags::CONCAT_TAGIDS_KEY => '5',
            AbstractEquipment::CONCAT_EQUIPMENT_KEY => '4',
        ], new FakeTranslator(), $metadata, isShared: $isShared);
    }
}

<?php

declare(strict_types=1);

namespace Runalyze\Configuration;

use DB;
use LogicException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Configuration\SettingsFieldView;
use Runalyze\Parameter\Boolean;
use Runalyze\Parameter\SelectRow;
use Runalyze\Parameter\Textline;
use SessionAccountHandler;
use Symfony\Component\DomCrawler\Crawler;

final class FormularFieldWithUnitAndSizeFixture extends \FormularField
{
    public ?string $capturedUnit = null;

    public ?string $capturedSize = null;

    public function setUnit(string $unit): void
    {
        $this->capturedUnit = $unit;
    }

    public function setSize(string $size): void
    {
        $this->capturedSize = $size;
    }

    protected function getFieldCode(): string
    {
        return '';
    }
}

final class FormularFieldWithoutUnitOrSizeFixture extends \FormularField
{
    protected function getFieldCode(): string
    {
        return '';
    }
}

/**
 * Characterization test for FieldFactory.
 */
#[Group('default')]
final class FieldFactoryTest extends TestCase
{
    private FieldFactory $factory;

    protected function setUp(): void
    {
        $this->factory = new FieldFactory();
    }

    public function testStructuredFieldsetProvidesChoicesWithoutCreatingLegacyWidgets(): void
    {
        $fieldset = new Fieldset('Settings', legacy: false);
        $fieldset->addHandle(new Handle('MAINSPORT', new SelectRow('2', [
            'table' => 'sport',
            'column' => 'name',
        ])), [
            'label' => 'Main sport',
        ], [
            1 => 'Running',
            2 => 'Cycling & hiking',
        ]);
        $fieldset->addHandle(new Handle('FLAG', new Boolean(false)));
        $fieldset->addHandle(new Handle('LOCATION', new Textline('Berlin, de')), [
            'tooltip' => 'Weather location',
            'size' => 'middle-size',
        ]);

        [$sport, $flag, $location] = $fieldset->templateData()['fields'];
        $this->assertSame('select', $sport->kind);
        $this->assertSame([
            [
                'value' => '1',
                'label' => 'Running',
                'selected' => false,
            ],
            [
                'value' => '2',
                'label' => 'Cycling & hiking',
                'selected' => true,
            ],
        ], $sport->choices);
        $this->assertSame('checkbox', $flag->kind);
        $this->assertFalse($flag->checked);
        $this->assertSame('text', $location->kind);
        $this->assertSame('Berlin, de', $location->value);
        $this->assertSame('Weather location', $location->tooltip);
        $this->assertSame('middle-size', $location->size);
        $this->assertSame('w100 block', $location->layout);
    }

    public function testStructuredFieldPreservesAdditionalCssWithDefaultAndExplicitLayout(): void
    {
        $handle = new Handle('LOCATION', new Textline('Berlin, de'));

        $this->assertSame('w100 block custom-class', SettingsFieldView::fromHandle($handle, [
            'css' => 'custom-class',
        ])->layout);
        $this->assertSame('w50 custom-class', SettingsFieldView::fromHandle($handle, [
            'layout' => 'w50',
            'css' => 'custom-class',
        ])->layout);
        $this->assertSame('w50', SettingsFieldView::fromHandle($handle, [
            'layout' => 'w50',
        ])->layout);
    }

    public function testStructuredRowFieldRequiresExplicitAccountChoices(): void
    {
        $handle = new Handle('MAINSPORT', new SelectRow('1', [
            'table' => 'sport',
            'column' => 'name',
        ]));

        $this->expectException(LogicException::class);
        SettingsFieldView::fromHandle($handle);
    }

    public function testExplicitRowOptionsBypassLegacyDatabaseLookup(): void
    {
        $handle = new Handle('MAINSPORT', new SelectRow('1', [
            'table' => 'sport',
            'column' => 'name',
        ]));

        foreach ([[
            1 => 'Running',
            2 => 'Cycling',
        ], []] as $options) {
            $field = $this->factory->FieldFor($handle, [], $options);

            $this->assertSame(\FormularSelectBox::class, $field::class);
            $property = new \ReflectionProperty(\FormularSelectBox::class, 'options');
            $this->assertSame($options, $property->getValue($field));
        }
    }

    #[Group('dependsOnOldDatabase')]
    public function testLegacyRowOptionsAreReloadedForEachAccount(): void
    {
        $database = DB::getInstance();
        $database->beginTransaction();

        try {
            $insert = $database->prepare('INSERT INTO ' . PREFIX . 'sport (accountid, name) VALUES (?, ?)');
            $insert->execute([0, 'First account sport']);
            $firstId = (string) $database->lastInsertId();
            $insert->execute([1, 'Second account sport']);
            $secondId = (string) $database->lastInsertId();

            $handle = new Handle('MAINSPORT', new SelectRow($firstId, [
                'table' => 'sport',
                'column' => 'name',
            ]));
            $render = fn (int $accountId): Crawler => SessionAccountHandler::withAccountIdResolver(
                static fn (): int => $accountId,
                fn (): Crawler => new Crawler($this->factory->FieldFor($handle)->getCode())
            );

            $first = $render(0);
            $this->assertSame('First account sport', $first->filter('option[value="' . $firstId . '"]')->text());
            $this->assertCount(0, $first->filter('option[value="' . $secondId . '"]'));

            $second = $render(1);
            $this->assertSame('Second account sport', $second->filter('option[value="' . $secondId . '"]')->text());
            $this->assertCount(0, $second->filter('option[value="' . $firstId . '"]'));

            $insert->execute([0, 'New first account sport']);
            $newId = (string) $database->lastInsertId();
            $updated = $render(0);
            $this->assertSame('New first account sport', $updated->filter('option[value="' . $newId . '"]')->text());
            $this->assertCount(0, $updated->filter('option[value="' . $secondId . '"]'));
        } finally {
            $database->rollBack();
        }
    }

    public function testExplicitRowOptionsRenderTheSelectedValue(): void
    {
        $handle = new Handle('MAINSPORT', new SelectRow('2', [
            'table' => 'sport',
            'column' => 'name',
        ]));
        $page = new Crawler($this->factory->FieldFor($handle, [
            'label' => 'Main sport',
        ], [
            1 => 'Running',
            2 => 'Cycling',
        ])->getCode());

        $this->assertSame('Main sport', $page->filter('label[for="MAINSPORT"]')->text());
        $this->assertCount(2, $page->filter('select[name="MAINSPORT"] option'));
        $this->assertSame('2', $page->filter('option[selected]')->attr('value'));
        $this->assertSame('Cycling', $page->filter('option[selected]')->text());
    }

    public function testTextFieldRendersValueTooltipUnitAndLayout(): void
    {
        $field = $this->factory->FieldFor(new Handle('DISTANCE', new Textline('12.5')), [
            'label' => 'Distance',
            'tooltip' => 'Distance in kilometres',
            'unit' => 'km',
            'size' => 'custom-size',
            'css' => 'custom-class',
            'layout' => 'w50',
        ]);
        $page = new Crawler($field->getCode());

        $this->assertCount(1, $page->filter('div.w50.custom-class'));
        $this->assertSame('Distance in kilometres', $page->filter('label span[rel="tooltip"]')->attr('title'));
        $this->assertSame('12.5', $page->filter('input.custom-size[name="DISTANCE"]')->attr('value'));
        $this->assertSame('km', $page->filter('label.input-unit')->text());
    }

    public function testSetAttributesToFieldCallsSetUnitWhenPresentAndOptionNonEmpty(): void
    {
        $field = new FormularFieldWithUnitAndSizeFixture('key', 'label');
        $options = [
            'unit' => 'km',
            'size' => '',
            'css' => '',
            'layout' => '',
        ];

        $this->callSetAttributesToField($field, $options);

        $this->assertSame('km', $field->capturedUnit);
    }

    public function testSetAttributesToFieldSkipsSetUnitWhenMethodDoesNotExist(): void
    {
        $field = new FormularFieldWithoutUnitOrSizeFixture('key', 'label');
        $options = [
            'unit' => 'km',
            'size' => '',
            'css' => 'custom-class',
            'layout' => 'w50',
        ];

        $this->callSetAttributesToField($field, $options);

        $this->assertSame(['custom-class'], $this->getLayoutClasses($field));
        $this->assertSame('w50', $this->getLayout($field));
    }

    public function testSetAttributesToFieldSkipsSetUnitWhenOptionIsEmpty(): void
    {
        $field = new FormularFieldWithUnitAndSizeFixture('key', 'label');
        $options = [
            'unit' => '',
            'size' => '',
            'css' => '',
            'layout' => '',
        ];

        $this->callSetAttributesToField($field, $options);

        $this->assertNull($field->capturedUnit);
    }

    public function testSetAttributesToFieldCallsSetSizeWhenPresentAndOptionNonEmpty(): void
    {
        $field = new FormularFieldWithUnitAndSizeFixture('key', 'label');
        $options = [
            'unit' => '',
            'size' => 'small',
            'css' => '',
            'layout' => '',
        ];

        $this->callSetAttributesToField($field, $options);

        $this->assertSame('small', $field->capturedSize);
    }

    public function testSetAttributesToFieldSkipsSetSizeWhenMethodDoesNotExist(): void
    {
        $field = new FormularFieldWithoutUnitOrSizeFixture('key', 'label');
        $options = [
            'unit' => '',
            'size' => 'small',
            'css' => 'custom-class',
            'layout' => 'w50',
        ];

        $this->callSetAttributesToField($field, $options);

        $this->assertSame(['custom-class'], $this->getLayoutClasses($field));
        $this->assertSame('w50', $this->getLayout($field));
    }

    public function testSetAttributesToFieldAddsLayoutClassWhenCssNonEmpty(): void
    {
        $field = new FormularFieldWithoutUnitOrSizeFixture('key', 'label');
        $options = [
            'unit' => '',
            'size' => '',
            'css' => 'my-css-class',
            'layout' => '',
        ];

        $this->callSetAttributesToField($field, $options);

        $this->assertSame(['my-css-class'], $this->getLayoutClasses($field));
    }

    public function testSetAttributesToFieldSetsLayoutWhenLayoutNonEmpty(): void
    {
        $field = new FormularFieldWithoutUnitOrSizeFixture('key', 'label');
        $options = [
            'unit' => '',
            'size' => '',
            'css' => '',
            'layout' => 'w50',
        ];

        $this->callSetAttributesToField($field, $options);

        $this->assertSame('w50', $this->getLayout($field));
    }

    public function testSetAttributesToFieldDoesNothingForAllEmptyOptions(): void
    {
        $field = new FormularFieldWithUnitAndSizeFixture('key', 'label');
        $options = [
            'unit' => '',
            'size' => '',
            'css' => '',
            'layout' => '',
        ];

        $this->callSetAttributesToField($field, $options);

        $this->assertNull($field->capturedUnit);
        $this->assertNull($field->capturedSize);
        $this->assertSame('', $this->getLayout($field));
        $this->assertSame([], $this->getLayoutClasses($field));
    }

    private function getLayout(\FormularField $field): string
    {
        $property = new \ReflectionProperty(\FormularField::class, 'layout');

        return $property->getValue($field);
    }

    /**
     * @return list<string>
     */
    private function getLayoutClasses(\FormularField $field): array
    {
        $property = new \ReflectionProperty(\FormularField::class, 'layoutClasses');

        return $property->getValue($field);
    }

    /**
     * @param array<string, string> $options
     */
    private function callSetAttributesToField(\FormularField $field, array &$options): void
    {
        $closure = \Closure::bind(
            function (\FormularField $field, array &$options): void {
                $this->setAttributesToField($field, $options);
            },
            $this->factory,
            FieldFactory::class
        );

        $closure($field, $options);
    }
}

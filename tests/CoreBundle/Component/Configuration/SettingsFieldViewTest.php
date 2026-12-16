<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Configuration;

use LogicException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Configuration\SettingsFieldset;
use Runalyze\Bundle\CoreBundle\Component\Configuration\SettingsFieldView;
use Runalyze\Configuration\Handle;
use Runalyze\Parameter\Boolean;
use Runalyze\Parameter\Select;
use Runalyze\Parameter\SelectRow;
use Runalyze\Parameter\Textline;

#[Group('default')]
final class SettingsFieldViewTest extends TestCase
{
    public function testFieldsetProvidesStructuredFields(): void
    {
        $fieldset = new SettingsFieldset('Settings');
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

        $data = $fieldset->templateData();
        $this->assertSame('', $data['id']);
        $this->assertSame('Settings', $data['title']);
        $this->assertFalse($data['collapsed']);
        [$sport, $flag, $location] = $data['fields'];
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
        $this->expectExceptionMessageIsOrContains('Settings row choices must be provided explicitly.');
        SettingsFieldView::fromHandle($handle);
    }

    public function testExplicitEmptyRowChoicesAreAllowed(): void
    {
        $handle = new Handle('MAINSPORT', new SelectRow('1'));

        $view = SettingsFieldView::fromHandle($handle, [], []);

        $this->assertSame('select', $view->kind);
        $this->assertSame([], $view->choices);
    }

    public function testFieldsUseHandleValuesInsteadOfPostedValues(): void
    {
        $previousPost = $_POST;
        $_POST = [
            'LOCATION' => 'Posted location',
            'FLAG' => 'on',
            'CHOICE' => '1',
            'MAINSPORT' => '1',
        ];

        try {
            $text = SettingsFieldView::fromHandle(new Handle('LOCATION', new Textline('')));
            $checkbox = SettingsFieldView::fromHandle(new Handle('FLAG', new Boolean(false)));
            $select = SettingsFieldView::fromHandle(new Handle('CHOICE', new Select('', [
                'options' => [
                    '' => 'None',
                    1 => 'Running',
                ],
            ])));
            $row = SettingsFieldView::fromHandle(new Handle('MAINSPORT', new SelectRow('')), [], [
                1 => 'Running',
                2 => 'Cycling',
            ]);

            $this->assertSame('', $text->value);
            $this->assertFalse($checkbox->checked);
            $this->assertSame('', $select->value);
            $this->assertTrue($select->choices[0]['selected']);
            $this->assertFalse($select->choices[1]['selected']);
            $this->assertFalse($row->choices[0]['selected']);
            $this->assertFalse($row->choices[1]['selected']);
        } finally {
            $_POST = $previousPost;
        }
    }

    public function testTextFieldPreservesLabelTooltipUnitSizeAndLayout(): void
    {
        $field = SettingsFieldView::fromHandle(new Handle('DISTANCE', new Textline('12.5')), [
            'label' => 'Distance',
            'tooltip' => 'Distance in kilometres',
            'unit' => 'km',
            'size' => 'custom-size',
            'css' => 'custom-class',
            'layout' => 'w50',
        ]);

        $this->assertSame('DISTANCE', $field->name);
        $this->assertSame('Distance', $field->label);
        $this->assertSame('Distance in kilometres', $field->tooltip);
        $this->assertSame('12.5', $field->value);
        $this->assertSame('km', $field->unit);
        $this->assertSame('custom-size', $field->size);
        $this->assertSame('w50 custom-class', $field->layout);
    }

    public function testFieldsetReflectsUpdatedHandleValues(): void
    {
        $handle = new Handle('LOCATION', new Textline('Berlin'));
        $fieldset = new SettingsFieldset('Settings');
        $fieldset->addHandle($handle);

        $this->assertSame('Berlin', $fieldset->templateData()['fields'][0]->value);

        $handle->object()->set('Hamburg');

        $this->assertSame('Hamburg', $fieldset->templateData()['fields'][0]->value);
    }
}

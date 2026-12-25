<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Configuration;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\Boolean;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\Parameter;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\Select;
use Runalyze\Bundle\CoreBundle\Component\Configuration\SettingsField;

#[Group('default')]
final class SettingsFieldTest extends TestCase
{
    public function testSelectFieldMarksTheCurrentChoice(): void
    {
        $field = new SettingsField('MAINSPORT', new Select('2', [
            1 => 'Running',
            2 => 'Cycling & hiking',
        ]), 'Main sport');

        $this->assertSame('select', $field->getKind());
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
        ], $field->getChoices());
    }

    public function testCheckboxFieldReflectsItsValue(): void
    {
        $this->assertSame('checkbox', new SettingsField('FLAG', new Boolean(true), 'Flag')->getKind());
        $this->assertTrue(new SettingsField('FLAG', new Boolean(true), 'Flag')->isChecked());
        $this->assertFalse(new SettingsField('FLAG', new Boolean(false), 'Flag')->isChecked());
    }

    public function testTextFieldHasNeitherChoicesNorCheckedState(): void
    {
        $field = new SettingsField('LOCATION', new Parameter('Berlin, de'), 'Location');

        $this->assertSame('text', $field->getKind());
        $this->assertSame('Berlin, de', $field->getValue());
        $this->assertSame([], $field->getChoices());
        $this->assertFalse($field->isChecked());
    }

    public function testUpdateReportsOnlyChangedValues(): void
    {
        $field = new SettingsField('DAYS', new Parameter(7), 'Days');

        $this->assertFalse($field->update(7));
        $this->assertTrue($field->update(10));
        $this->assertSame('10', $field->getValue());
        $this->assertFalse($field->update(10));
    }
}

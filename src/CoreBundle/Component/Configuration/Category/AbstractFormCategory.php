<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Configuration\Category;

use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\Boolean;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\FloatingPoint;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\Parameter;
use Runalyze\Bundle\CoreBundle\Component\Configuration\SettingsField;
use Runalyze\Bundle\CoreBundle\Services\ReloadFlag;
use Twig\Markup;

abstract class AbstractFormCategory extends AbstractCategory
{
    protected function createCheckbox(string $key, string $label, string $tooltip = '', int $reloadFlag = ReloadFlag::NONE): SettingsField
    {
        return new SettingsField($key, new Boolean($this->Variables[$key] === 'true'), $label, $tooltip, $reloadFlag);
    }

    protected function createIntegerField(string $key, string|Markup $label, string $tooltip = '', int $reloadFlag = ReloadFlag::NONE, string $unit = ''): SettingsField
    {
        return new SettingsField($key, new Parameter((int) $this->Variables[$key]), $label, $tooltip, $reloadFlag, $unit);
    }

    protected function createDecimalField(string $key, string $label, string $tooltip = '', int $reloadFlag = ReloadFlag::NONE, ?float $min = null, ?float $max = null, bool $nullable = false): SettingsField
    {
        $parameter = new FloatingPoint(null, $min, $max, $nullable);
        $parameter->setFromString((string) $this->Variables[$key]);

        return new SettingsField($key, $parameter, $label, $tooltip, $reloadFlag);
    }
}

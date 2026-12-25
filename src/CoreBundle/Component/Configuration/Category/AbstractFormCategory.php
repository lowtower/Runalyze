<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Configuration\Category;

use Runalyze\Bundle\CoreBundle\Component\Configuration\SettingsField;
use Runalyze\Bundle\CoreBundle\Services\ReloadFlag;
use Runalyze\Parameter\Boolean;
use Runalyze\Parameter\FloatingPoint;
use Runalyze\Parameter\Integer;

abstract class AbstractFormCategory extends AbstractCategory
{
    protected function createCheckbox(string $key, string $label, string $tooltip = '', int $reloadFlag = ReloadFlag::NONE): SettingsField
    {
        return new SettingsField($key, new Boolean($this->Variables[$key] === 'true'), $label, $tooltip, $reloadFlag);
    }

    protected function createIntegerField(string $key, string $label, string $tooltip = '', int $reloadFlag = ReloadFlag::NONE, string $unit = ''): SettingsField
    {
        return new SettingsField($key, new Integer((int) $this->Variables[$key]), $label, $tooltip, $reloadFlag, $unit);
    }

    /**
     * @param array{min?: float, max?: float, null?: bool} $limits
     */
    protected function createDecimalField(string $key, string $label, string $tooltip = '', int $reloadFlag = ReloadFlag::NONE, array $limits = []): SettingsField
    {
        $parameter = new FloatingPoint(null, $limits);
        $parameter->setFromString((string) $this->Variables[$key]);

        return new SettingsField($key, $parameter, $label, $tooltip, $reloadFlag);
    }
}

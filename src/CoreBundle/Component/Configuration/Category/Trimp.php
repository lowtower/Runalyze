<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Configuration\Category;

use Runalyze\Bundle\CoreBundle\Component\Configuration\SettingsFieldset;
use Runalyze\Bundle\CoreBundle\Services\ReloadFlag;

class Trimp extends AbstractFormCategory
{
    /**
     * @return array<string, string>
     */
    public function getDefaultVariables(): array
    {
        return [
            'ATL_DAYS' => '7',
            'CTL_DAYS' => '42',
            'TRIMP_MODEL_IN_PERCENT' => 'true',
            'TSB_IN_PERCENT' => 'false',
        ];
    }

    public function createSettingsFieldset(): SettingsFieldset
    {
        return new SettingsFieldset(
            'trimp',
            $this->translator->trans('TRIMP'),
            [
                $this->createIntegerField(
                    'ATL_DAYS',
                    $this->translator->trans('Days for ATL'),
                    $this->translator->trans('Number of days for ATL time constant'),
                    ReloadFlag::PLUGINS
                ),
                $this->createIntegerField(
                    'CTL_DAYS',
                    $this->translator->trans('Days for CTL'),
                    $this->translator->trans('Number of days for CTL time constant'),
                    ReloadFlag::PLUGINS
                ),
                $this->createCheckbox(
                    'TRIMP_MODEL_IN_PERCENT',
                    $this->translator->trans('Show ATL/CTL in percent of your maximum'),
                    $this->translator->trans('By default ATL/CTL are scaled based on your historical maximum. '
                        . 'This can lead to wrong assumptions if you were overtrained. '
                        . 'Deactivate this option in that case.'),
                    ReloadFlag::PLUGINS
                ),
                $this->createCheckbox(
                    'TSB_IN_PERCENT',
                    $this->translator->trans('Show TSB in percent of ATL/CTL'),
                    $this->translator->trans('The scale of TSB values depends on your ATL/CTL. '
                        . 'You can display TSB as percentage of your current ATL/CTL to keep consistency.'),
                    ReloadFlag::PLUGINS
                ),
            ]
        );
    }
}

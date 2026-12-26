<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Configuration\Category;

use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\DataBrowserMode;
use Runalyze\Bundle\CoreBundle\Component\Configuration\SettingsField;
use Runalyze\Bundle\CoreBundle\Component\Configuration\SettingsFieldset;
use Runalyze\Bundle\CoreBundle\Services\ReloadFlag;

class DataBrowser extends AbstractFormCategory
{
    /**
     * @return array<string, string>
     */
    public function getDefaultVariables(): array
    {
        return [
            'DB_DISPLAY_MODE' => 'week',
            'DB_SHOW_DATASET_LABELS' => 'true',
            'DB_SHOW_CREATELINK_FOR_DAYS' => 'false',
            'DB_SHOW_ACTIVE_DAYS_ONLY' => 'false',
            'DB_REVERSE_MODE' => 'false',
        ];
    }

    public function showMonth(): bool
    {
        return $this->Variables['DB_DISPLAY_MODE'] === DataBrowserMode::MONTH;
    }

    public function showLabels(): bool
    {
        return $this->Variables['DB_SHOW_DATASET_LABELS'] === 'true';
    }

    public function showCreateLink(): bool
    {
        return $this->Variables['DB_SHOW_CREATELINK_FOR_DAYS'] === 'true';
    }

    public function showActiveDaysOnly(): bool
    {
        return $this->Variables['DB_SHOW_ACTIVE_DAYS_ONLY'] === 'true';
    }

    public function reverseMode(): bool
    {
        return $this->Variables['DB_REVERSE_MODE'] === 'true';
    }

    public function createSettingsFieldset(): SettingsFieldset
    {
        $mode = new DataBrowserMode($this->translator);
        $mode->set($this->Variables['DB_DISPLAY_MODE']);

        return new SettingsFieldset(
            'data-browser',
            $this->translator->trans('Calendar view'),
            [
                new SettingsField(
                    'DB_DISPLAY_MODE',
                    $mode,
                    $this->translator->trans('Calendar: mode'),
                    $this->translator->trans('Default mode for the calendar')
                ),
                $this->createCheckbox(
                    'DB_SHOW_DATASET_LABELS',
                    $this->translator->trans('Calendar: show labels for dataset'),
                    reloadFlag: ReloadFlag::DATA_BROWSER
                ),
                $this->createCheckbox(
                    'DB_SHOW_ACTIVE_DAYS_ONLY',
                    $this->translator->trans('Calendar: show days with activities only'),
                    reloadFlag: ReloadFlag::DATA_BROWSER
                ),
                $this->createCheckbox(
                    'DB_SHOW_CREATELINK_FOR_DAYS',
                    $this->translator->trans('Calendar: create button'),
                    $this->translator->trans('Add a link for every day to create a new activity.'),
                    ReloadFlag::DATA_BROWSER
                ),
                $this->createCheckbox(
                    'DB_REVERSE_MODE',
                    $this->translator->trans('Calendar') . ': ' . $this->translator->trans('reverse order'),
                    $this->translator->trans('Show days in reverse orders'),
                    ReloadFlag::DATA_BROWSER
                ),
            ]
        );
    }
}

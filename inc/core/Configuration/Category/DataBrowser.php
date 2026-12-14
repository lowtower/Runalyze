<?php

/**
 * This file contains class::DataBrowser
 * @package Runalyze\Configuration\Category
 */

namespace Runalyze\Configuration\Category;

use Runalyze\Bundle\CoreBundle\Services\ReloadFlag;
use Runalyze\Configuration\Fieldset;
use Runalyze\Parameter\Application\DataBrowserMode;
use Runalyze\Parameter\Boolean;

/**
 * Configuration category: Data browser
 * @author Hannes Christiansen
 * @package Runalyze\Configuration\Category
 */
class DataBrowser extends \Runalyze\Configuration\Category
{
    /**
     * Internal key
     */
    protected function key(): string
    {
        return 'data-browser';
    }

    protected function createHandles()
    {
        $this->createHandle('DB_DISPLAY_MODE', new DataBrowserMode($this->translator));
        $this->createHandle('DB_SHOW_DATASET_LABELS', new Boolean(true));
        $this->createHandle('DB_SHOW_CREATELINK_FOR_DAYS', new Boolean(false));
        $this->createHandle('DB_SHOW_ACTIVE_DAYS_ONLY', new Boolean(false));
        $this->createHandle('DB_REVERSE_MODE', new Boolean(false));
    }

    /**
     * @return DataBrowserMode
     */
    public function mode(): \Runalyze\Parameter
    {
        /** @var \Runalyze\Parameter\Application\DataBrowserMode $parameter */
        $parameter = $this->object('DB_DISPLAY_MODE');
        return $parameter;
    }

    /**
     * Show dataset labels
     * @return bool
     */
    public function showLabels(): mixed
    {
        return $this->get('DB_SHOW_DATASET_LABELS');
    }

    /**
     * @return bool
     */
    public function showCreateLink(): mixed
    {
        return $this->get('DB_SHOW_CREATELINK_FOR_DAYS');
    }

    /**
     * Show days with activities only
     * @return bool
     */
    public function showActiveDaysOnly(): mixed
    {
        return $this->get('DB_SHOW_ACTIVE_DAYS_ONLY');
    }

    /**
     * Show days with activities only
     * @return bool
     */
    public function reverseMode(): mixed
    {
        return $this->get('DB_REVERSE_MODE');
    }

    protected function registerOnchangeEvents()
    {
        $this->handle('DB_SHOW_DATASET_LABELS')
            ->registerOnchangeFlag((string) ReloadFlag::DATA_BROWSER);
        $this->handle('DB_SHOW_CREATELINK_FOR_DAYS')
            ->registerOnchangeFlag((string) ReloadFlag::DATA_BROWSER);
        $this->handle('DB_SHOW_ACTIVE_DAYS_ONLY')
            ->registerOnchangeFlag((string) ReloadFlag::DATA_BROWSER);
        $this->handle('DB_REVERSE_MODE')
            ->registerOnchangeFlag((string) ReloadFlag::DATA_BROWSER);

        $this->handle('DB_DISPLAY_MODE')
            ->registerOnchangeEvent(self::class . '::showNewTimerangeInDB');
    }

    public function Fieldset(bool $legacy = true): \Runalyze\Configuration\Fieldset
    {
        $Fieldset = new Fieldset($this->translator->trans('Calendar view'), $legacy, $this->translator);

        $Fieldset->addHandle($this->handle('DB_DISPLAY_MODE'), [
            'label' => $this->translator->trans('Calendar: mode'),
            'tooltip' => $this->translator->trans('Default mode for the calendar'),
        ]);

        $Fieldset->addHandle($this->handle('DB_SHOW_DATASET_LABELS'), [
            'label' => $this->translator->trans('Calendar: show labels for dataset'),
        ]);

        $Fieldset->addHandle($this->handle('DB_SHOW_ACTIVE_DAYS_ONLY'), [
            'label' => $this->translator->trans('Calendar: show days with activities only'),
        ]);

        $Fieldset->addHandle($this->handle('DB_SHOW_CREATELINK_FOR_DAYS'), [
            'label' => $this->translator->trans('Calendar: create button'),
            'tooltip' => $this->translator->trans('Add a link for every day to create a new activity.'),
        ]);

        $Fieldset->addHandle($this->handle('DB_REVERSE_MODE'), [
            'label' => $this->translator->trans('Calendar') . ': ' . $this->translator->trans('reverse order'),
            'tooltip' => $this->translator->trans('Show days in reverse orders'),
        ]);

        return $Fieldset;
    }

    /**
     * Reload data browser for new timerange
     */
    public static function showNewTimerangeInDB(): void
    {
        $mode = \Runalyze\Configuration::DataBrowser()->mode();

        $range = $mode->showMonth() ? 'month' : 'week';

        echo '<template data-runalyze-command="change-data-browser-range" data-runalyze-range="' . $range . '"></template>';
    }
}

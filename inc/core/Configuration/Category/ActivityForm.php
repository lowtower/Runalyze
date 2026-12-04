<?php

/**
 * This file contains class::ActivityForm
 * @package Runalyze\Configuration\Category
 */

namespace Runalyze\Configuration\Category;

use FormularInput;
use Runalyze\Configuration\Fieldset;
use Runalyze\Parameter\Application\ActivityCreationMode;
use Runalyze\Parameter\Application\DatabaseOrder;
use Runalyze\Parameter\Boolean;
use Runalyze\Parameter\Set;
use Runalyze\Parameter\Textline;

/**
 * Configuration category: Activity form
 * @author Hannes Christiansen
 * @package Runalyze\Configuration\Category
 */
class ActivityForm extends \Runalyze\Configuration\Category
{
    protected function key(): string
    {
        return 'activity-form';
    }

    protected function createHandles(): void
    {
        $this->createHandlesForLegends();
        $this->createHandlesForSettings();
    }

    private function createHandlesForLegends(): void
    {
        $this->createHandle('FORMULAR_SHOW_SPORT', new Boolean(true));
        $this->createHandle('FORMULAR_SHOW_GENERAL', new Boolean(true));
        $this->createHandle('FORMULAR_SHOW_DISTANCE', new Boolean(true));
        $this->createHandle('FORMULAR_SHOW_SPLITS', new Boolean(true));
        $this->createHandle('FORMULAR_SHOW_WEATHER', new Boolean(true));
        $this->createHandle('FORMULAR_SHOW_OTHER', new Boolean(true));
        $this->createHandle('FORMULAR_SHOW_NOTES', new Boolean(false));
        $this->createHandle('FORMULAR_SHOW_PUBLIC', new Boolean(false));
        $this->createHandle('FORMULAR_SHOW_ELEVATION', new Boolean(false));
        $this->createHandle('FORMULAR_SHOW_GPS', new Boolean(false));
    }

    /**
     * Show ...?
     * @param string $Key possible values: SPORT, GENERAL, DISTANCE, SPLITS,
     * WEATHER, OTHER, NOTES, PUBLIC, ELEVATION, GPS
     */
    public function show(string $Key): bool
    {
        return $this->get('FORMULAR_SHOW_' . $Key);
    }

    /**
     * @param string $Key possible values: SPORT, GENERAL, DISTANCE, SPLITS,
     * WEATHER, OTHER, NOTES, PUBLIC, ELEVATION, GPS
     */
    public function update(string $Key, string $flag): void
    {
        $this->object('FORMULAR_SHOW_' . $Key)->setFromString($flag);
        $this->updateValue($this->handle('FORMULAR_SHOW_' . $Key));
    }

    private function createHandlesForSettings(): void
    {
        $this->createHandle('TRAINING_CREATE_MODE', new ActivityCreationMode($this->translator));
        $this->createHandle('TRAINING_DO_ELEVATION', new Boolean(true));
        $this->createHandle('TRAINING_LOAD_WEATHER', new Boolean(true));
        $this->createHandle('PLZ', new Textline(''));
        $this->createHandle('COMPUTE_KCAL', new Boolean(true));
        $this->createHandle('TRAINING_SORT_SPORTS', new DatabaseOrder($this->translator));
        $this->createHandle('TRAINING_SORT_TYPES', new DatabaseOrder($this->translator));
        $this->createHandle('TRAINING_SORT_SHOES', new DatabaseOrder($this->translator));
        $this->createHandle('GARMIN_IGNORE_IDS', new Set([]));
        $this->createHandle('DETECT_PAUSES', new Boolean(true));
        $this->createHandle('IMPORT_MAX_HR_USER', new Boolean(false)); // #TSC
    }

    public function creationMode(): ActivityCreationMode
    {
        /** @var ActivityCreationMode $parameter */
        $parameter = $this->object('TRAINING_CREATE_MODE');
        return $parameter;
    }

    /**
     * Correct elevation data?
     */
    public function correctElevation(): bool
    {
        return $this->get('TRAINING_DO_ELEVATION');
    }

    /**
     * Load weather forecast?
     */
    public function loadWeather(): bool
    {
        return $this->get('TRAINING_LOAD_WEATHER');
    }

    /**
     * Location for weather forecast
     */
    public function weatherLocation(): string
    {
        return $this->get('PLZ');
    }

    public function computeCalories(): bool
    {
        return $this->get('COMPUTE_KCAL');
    }

    /**
     * Order: sports
     */
    public function orderSports(): DatabaseOrder
    {
        /** @var DatabaseOrder $parameter */
        $parameter = $this->object('TRAINING_SORT_SPORTS');
        return $parameter;
    }

    /**
     * Order: types
     */
    public function orderTypes(): DatabaseOrder
    {
        /** @var DatabaseOrder $parameter */
        $parameter = $this->object('TRAINING_SORT_TYPES');
        return $parameter;
    }

    /**
     * Order: equipment
     */
    public function orderEquipment(): DatabaseOrder
    {
        /** @var DatabaseOrder $parameter */
        $parameter = $this->object('TRAINING_SORT_SHOES');
        return $parameter;
    }

    /**
     * Ignored activity IDs from Garmin
     */
    public function ignoredActivityIDs(): array
    {
        return $this->get('GARMIN_IGNORE_IDS');
    }

    /**
     * Add new ID to ignored ones
     */
    public function ignoreActivityID(string $ID): void
    {
        /** @var Set $parameter */
        $parameter = $this->object('GARMIN_IGNORE_IDS');
        $parameter->append($ID);

        $this->updateValue($this->handle('GARMIN_IGNORE_IDS'));
    }

    /**
     * Automatically detect pauses
     */
    public function detectPauses(): bool
    {
        return $this->get('DETECT_PAUSES');
    }

    public function Fieldset(): Fieldset
    {
        $Fieldset = new Fieldset($this->translator->trans('Activity form'));

        $Fieldset->addHandle($this->handle('TRAINING_CREATE_MODE'), [
            'label' => $this->translator->trans('Default window'),
        ]);

        $Fieldset->addHandle($this->handle('COMPUTE_KCAL'), [
            'label' => $this->translator->trans('Calculate energy'),
            'tooltip' => $this->translator->trans('Recalculate energy after changing duration by hand'),
        ]);

        $Fieldset->addHandle($this->handle('DETECT_PAUSES'), [
            'label' => $this->translator->trans('Detect pauses'),
            'tooltip' => $this->translator->trans('Detect pauses (distance not increasing) when importing training'),
        ]);

        // #TSC
        $Fieldset->addHandle($this->handle('IMPORT_MAX_HR_USER'), [
            'label' => 'Import max heart-rate',
            'tooltip' => 'If the imported (FIT) activity has a general maximal HR of the user it will set the users max HR',
        ]);

        $this->addHandlesForWeatherTo($Fieldset);
        $this->addHandlesForElevationTo($Fieldset);
        $this->addHandlesForSortingTo($Fieldset);

        return $Fieldset;
    }

    /**
     * Add handles for weather to fieldset
     */
    private function addHandlesForWeatherTo(Fieldset $Fieldset): void
    {
        $Fieldset->addHandle($this->handle('TRAINING_LOAD_WEATHER'), [
            'label' => $this->translator->trans('Automatically load weather conditions'),
            'tooltip' => $this->translator->trans('via openweathermap.org'),
        ]);

        $Fieldset->addHandle($this->handle('PLZ'), [
            'label' => $this->translator->trans('for weather: Location'),
            'tooltip' => $this->translator->trans('For loading weather data from openweathermap.org<br>e.g. <em>Berlin, de</em>'),
            'size' => FormularInput::$SIZE_MIDDLE,
        ]);
    }

    /**
     * Add handles for elevation to fieldset
     */
    private function addHandlesForElevationTo(Fieldset $Fieldset): void
    {
        $Fieldset->addHandle($this->handle('TRAINING_DO_ELEVATION'), [
            'label' => $this->translator->trans('Automatically correct elevation data'),
            'tooltip' => $this->translator->trans('Instead of using gps-elevation a correction via external services is possible.'),
        ]);
    }

    /**
     * Add handles for sorting to fieldset
     */
    private function addHandlesForSortingTo(Fieldset $Fieldset): void
    {
        $Fieldset->addHandle($this->handle('TRAINING_SORT_SPORTS'), [
            'label' => $this->translator->trans('Sort: sports'),
        ]);

        $Fieldset->addHandle($this->handle('TRAINING_SORT_TYPES'), [
            'label' => $this->translator->trans('Sort: activity types'),
        ]);

        $Fieldset->addHandle($this->handle('TRAINING_SORT_SHOES'), [
            'label' => $this->translator->trans('Sort: equipment'),
        ]);
    }
}

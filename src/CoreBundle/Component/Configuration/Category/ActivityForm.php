<?php

namespace Runalyze\Bundle\CoreBundle\Component\Configuration\Category;

use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\ActivityCreationMode;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\DatabaseOrder;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\Parameter;
use Runalyze\Bundle\CoreBundle\Component\Configuration\SettingsField;
use Runalyze\Bundle\CoreBundle\Component\Configuration\SettingsFieldset;

class ActivityForm extends AbstractFormCategory
{
    /**
     * @return array<string, string>
     */
    public function getDefaultVariables(): array
    {
        return [
            'TRAINING_CREATE_MODE' => 'upload',
            'TRAINING_DO_ELEVATION' => 'true',
            'TRAINING_LOAD_WEATHER' => 'true',
            'PLZ' => '',
            'COMPUTE_KCAL' => 'true',
            'TRAINING_SORT_SPORTS' => 'id-asc',
            'TRAINING_SORT_TYPES' => 'id-asc',
            'TRAINING_SORT_SHOES' => 'id-asc',
            // Retain the retired preference until historical data cleanup.
            'GARMIN_IGNORE_IDS' => '',
            'DETECT_PAUSES' => 'true',
            'IMPORT_MAX_HR_USER' => 'false',
            'FORMULAR_SHOW_SPORT' => 'true',
            'FORMULAR_SHOW_GENERAL' => 'true',
            'FORMULAR_SHOW_DISTANCE' => 'true',
            'FORMULAR_SHOW_SPLITS' => 'true',
            'FORMULAR_SHOW_WEATHER' => 'true',
            'FORMULAR_SHOW_OTHER' => 'true',
            'FORMULAR_SHOW_NOTES' => 'false',
            'FORMULAR_SHOW_PUBLIC' => 'false',
            'FORMULAR_SHOW_ELEVATION' => 'false',
            'FORMULAR_SHOW_GPS' => 'false',
        ];
    }

    public function fieldSetIsCollapsed(string $key): bool
    {
        return isset($this->Variables['FORMULAR_SHOW_' . $key]) && $this->Variables['FORMULAR_SHOW_' . $key] !== 'true';
    }

    public function isAutomaticElevationCorrectionActivated(): bool
    {
        return $this->Variables['TRAINING_DO_ELEVATION'] === 'true';
    }

    public function isAutomaticWeatherForecastActivated(): bool
    {
        return $this->Variables['TRAINING_LOAD_WEATHER'] === 'true';
    }

    public function getDefaultLocationForWeatherForecast(): string
    {
        return $this->Variables['PLZ'];
    }

    public function isComputingEnergyActivated(): bool
    {
        return $this->Variables['COMPUTE_KCAL'] === 'true';
    }

    public function isAutomaticPauseDetectionActivated(): bool
    {
        return $this->Variables['DETECT_PAUSES'] === 'true';
    }

    public function getDatabaseOrderForSport(): DatabaseOrder
    {
        return $this->getDatabaseOrderFor('TRAINING_SORT_SPORTS');
    }

    public function getDatabaseOrderForTypes(): DatabaseOrder
    {
        return $this->getDatabaseOrderFor('TRAINING_SORT_TYPES');
    }

    public function getDatabaseOrderForEquipment(): DatabaseOrder
    {
        return $this->getDatabaseOrderFor('TRAINING_SORT_SHOES');
    }

    protected function getDatabaseOrderFor(string $key): DatabaseOrder
    {
        $order = new DatabaseOrder($this->translator);
        $order->set($this->Variables[$key]);

        return $order;
    }

    public function updateFieldVisibility(string $legendKey, string $value): void
    {
        $this->Variables['FORMULAR_SHOW_' . $legendKey] = $value;
    }

    public function createSettingsFieldset(): SettingsFieldset
    {
        $creationMode = new ActivityCreationMode($this->translator);
        $creationMode->set($this->Variables['TRAINING_CREATE_MODE']);

        return new SettingsFieldset(
            'activity-form',
            $this->translator->trans('Activity form'),
            [
                new SettingsField(
                    'TRAINING_CREATE_MODE',
                    $creationMode,
                    $this->translator->trans('Default window')
                ),
                $this->createCheckbox(
                    'COMPUTE_KCAL',
                    $this->translator->trans('Calculate energy'),
                    $this->translator->trans('Recalculate energy after changing duration by hand')
                ),
                $this->createCheckbox(
                    'DETECT_PAUSES',
                    $this->translator->trans('Detect pauses'),
                    $this->translator->trans('Detect pauses (distance not increasing) when importing TCX files')
                ),
                $this->createCheckbox(
                    'IMPORT_MAX_HR_USER',
                    'Import max heart-rate',
                    'If the imported (FIT) activity has a general maximal HR of the user it will set the users max HR'
                ),
                $this->createCheckbox(
                    'TRAINING_LOAD_WEATHER',
                    $this->translator->trans('Automatically load weather conditions'),
                    $this->translator->trans('via openweathermap.org')
                ),
                new SettingsField(
                    'PLZ',
                    new Parameter($this->getDefaultLocationForWeatherForecast()),
                    $this->translator->trans('for weather: Location'),
                    $this->translator->trans('For loading weather data from openweathermap.org<br>e.g. <em>Berlin, de</em>'),
                    size: 'middle-size'
                ),
                $this->createCheckbox(
                    'TRAINING_DO_ELEVATION',
                    $this->translator->trans('Automatically correct elevation data'),
                    $this->translator->trans('Instead of using gps-elevation a correction via external services is possible.')
                ),
                new SettingsField(
                    'TRAINING_SORT_SPORTS',
                    $this->getDatabaseOrderForSport(),
                    $this->translator->trans('Sort: sports')
                ),
                new SettingsField(
                    'TRAINING_SORT_TYPES',
                    $this->getDatabaseOrderForTypes(),
                    $this->translator->trans('Sort: activity types')
                ),
                new SettingsField(
                    'TRAINING_SORT_SHOES',
                    $this->getDatabaseOrderForEquipment(),
                    $this->translator->trans('Sort: equipment')
                ),
            ]
        );
    }
}

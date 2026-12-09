<?php

/**
 * This file contains class::Privacy
 * @package Runalyze\Configuration\Category
 */

namespace Runalyze\Configuration\Category;

use Runalyze\Bundle\CoreBundle\Services\ReloadFlag;
use Runalyze\Configuration\Fieldset;
use Runalyze\Parameter\Application\ActivityRoutePrivacy;
use Runalyze\Parameter\Boolean;

/**
 * Configuration category: Privacy
 * @author Hannes Christiansen
 * @package Runalyze\Configuration\Category
 */
class Privacy extends \Runalyze\Configuration\Category
{
    /**
     * Internal key
     */
    protected function key(): string
    {
        return 'privacy';
    }

    protected function createHandles()
    {
        $this->createHandle('TRAINING_LIST_PUBLIC', new Boolean(false));
        $this->createHandle('TRAINING_LIST_ALL', new Boolean(false));
        $this->createHandle('TRAINING_LIST_STATISTICS', new Boolean(false));
        $this->createHandle('TRAINING_MAP_PUBLIC_MODE', new ActivityRoutePrivacy($this->translator));
    }

    public function listIsPublic(): bool
    {
        return $this->get('TRAINING_LIST_PUBLIC');
    }

    public function showPrivateActivitiesInList(): bool
    {
        return $this->get('TRAINING_LIST_ALL');
    }

    public function showStatisticsInList(): bool
    {
        return $this->get('TRAINING_LIST_STATISTICS');
    }

    public function RoutePrivacy(): ActivityRoutePrivacy
    {
        /** @var ActivityRoutePrivacy $parameter */
        $parameter = $this->object('TRAINING_MAP_PUBLIC_MODE');
        return $parameter;
    }

    protected function registerOnchangeEvents()
    {
        $this->handle('TRAINING_LIST_PUBLIC')
            ->registerOnchangeFlag((string) ReloadFlag::DATA_BROWSER);
    }

    public function Fieldset(): \Runalyze\Configuration\Fieldset
    {
        $Fieldset = new Fieldset($this->translator->trans('Privacy'));

        $Fieldset->addInfo($this->translator->trans('You can define the default privacy of new activities by sport type in the associated sport configuration.'));

        $Fieldset->addHandle($this->handle('TRAINING_LIST_PUBLIC'), [
            'label' => $this->translator->trans('Public athlete page: active'),
            'tooltip' => $this->translator->trans('If activated: Everyone can see a list of all your (public) activities.'),
        ]);

        $Fieldset->addHandle($this->handle('TRAINING_LIST_ALL'), [
            'label' => $this->translator->trans('Public athlete page: private workouts'),
            'tooltip' => $this->translator->trans('If activated: Display a summary for each private activity in the public activity list.'),
        ]);

        $Fieldset->addHandle($this->handle('TRAINING_LIST_STATISTICS'), [
            'label' => $this->translator->trans('Public athlete page: general statistics'),
            'tooltip' => $this->translator->trans('Show some general statistics above the activity list'),
        ]);

        $Fieldset->addHandle($this->handle('TRAINING_MAP_PUBLIC_MODE'), [
            'label' => $this->translator->trans('Public activities: show map'),
            'tooltip' => $this->translator->trans('You can hide the map for public activities'),
        ]);

        return $Fieldset;
    }
}

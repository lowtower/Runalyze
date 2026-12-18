<?php

/**
 * This file contains class::Privacy
 * @package Runalyze\Configuration\Category
 */

namespace Runalyze\Configuration\Category;

use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\ActivityRoutePrivacy;
use Runalyze\Bundle\CoreBundle\Services\ReloadFlag;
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

    protected function registerReloadFlags(): void
    {
        $this->handle('TRAINING_LIST_PUBLIC')
            ->setReloadFlag(ReloadFlag::DATA_BROWSER);
    }
}

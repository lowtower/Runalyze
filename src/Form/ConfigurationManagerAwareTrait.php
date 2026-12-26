<?php

namespace App\Form;

use App\Component\Configuration\RunalyzeConfigurationList;
use App\Services\Configuration\ConfigurationManager;

trait ConfigurationManagerAwareTrait
{
    protected readonly ConfigurationManager $ConfigurationManager;

    public function getConfigurationList(): RunalyzeConfigurationList
    {
        return $this->ConfigurationManager->getList();
    }
}

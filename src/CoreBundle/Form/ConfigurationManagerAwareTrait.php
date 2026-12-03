<?php

namespace Runalyze\Bundle\CoreBundle\Form;

use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;

trait ConfigurationManagerAwareTrait
{
    protected readonly ConfigurationManager $ConfigurationManager;

    public function getConfigurationList(): RunalyzeConfigurationList
    {
        return $this->ConfigurationManager->getList();
    }
}

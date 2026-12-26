<?php

declare(strict_types=1);

namespace App\Twig;

use App\Component\Configuration\RunalyzeConfigurationList;
use App\Component\Configuration\UnitSystem;
use App\Entity\Account;
use App\Services\Configuration\ConfigurationManager;

class ConfigurationExtension
{
    public function __construct(
        protected ConfigurationManager $ConfigurationManager
    ) {}

    #[\Twig\Attribute\AsTwigFunction(name: 'configVar')]
    public function configVar(string $key): mixed
    {
        return $this->ConfigurationManager->getList()
            ->get($key);
    }

    #[\Twig\Attribute\AsTwigFunction(name: 'config')]
    public function config(?Account $account = null): ?RunalyzeConfigurationList
    {
        return $this->ConfigurationManager->getList($account);
    }

    #[\Twig\Attribute\AsTwigFunction(name: 'unitSystem')]
    public function unitSystem(?Account $account = null): UnitSystem
    {
        return $this->ConfigurationManager->getList($account)
            ->getUnitSystem();
    }
}

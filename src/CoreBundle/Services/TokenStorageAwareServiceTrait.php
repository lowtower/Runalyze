<?php

namespace Runalyze\Bundle\CoreBundle\Services;

use Runalyze\Bundle\CoreBundle\Entity\Account;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

trait TokenStorageAwareServiceTrait
{
    protected TokenStorageInterface $TokenStorageInterface;

    protected function getUser(): ?Account
    {
        $user = $this->TokenStorageInterface->getToken()?->getUser();

        return $user instanceof Account ? $user : null;
    }
}

<?php

namespace App\Services;

use App\Entity\Account;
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

<?php

declare(strict_types=1);

namespace App\Services;

use App\Component\Configuration\Category\Privacy;
use App\Entity\Account;
use App\Entity\Raceresult;
use App\Entity\Training;
use App\Services\Configuration\ConfigurationManager;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

class PrivacyGuard
{
    use TokenStorageAwareServiceTrait;

    public function __construct(
        TokenStorageInterface $tokenStorage,
        protected ConfigurationManager $ConfigurationManager
    ) {
        $this->TokenStorageInterface = $tokenStorage;
    }

    protected function getPrivacyFor(Account $account): Privacy
    {
        return $this->ConfigurationManager->getList($account)
            ->getPrivacy();
    }

    public function isMapVisible(Training $activity, ?Raceresult $raceresult = null): bool
    {
        $user = $this->getUser();

        if ($user instanceof Account && $user->getId() === $activity->getAccount()->getId()) {
            return true;
        }

        $mapVisibility = $this->getPrivacyFor($activity->getAccount())
            ->getRoutePrivacy();

        if ($mapVisibility->showRace()) {
            return $raceresult instanceof Raceresult;
        }

        return $mapVisibility->showAlways();
    }
}

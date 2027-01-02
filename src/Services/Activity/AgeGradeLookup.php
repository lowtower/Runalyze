<?php

declare(strict_types=1);

namespace App\Services\Activity;

use App\Component\Account\AccountLocalDate;
use App\Component\Running\RunningAgeGradeLookup;
use App\Entity\Account;
use App\Services\TokenStorageAwareServiceTrait;
use Runalyze\AgeGrade\Table\FemaleTable;
use Runalyze\AgeGrade\Table\FemaleTrackTable;
use Runalyze\AgeGrade\Table\MaleTable;
use Runalyze\AgeGrade\Table\MaleTrackTable;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

class AgeGradeLookup
{
    use TokenStorageAwareServiceTrait;

    public function __construct(
        TokenStorageInterface $tokenStorage,
        private readonly ClockInterface $clock
    ) {
        $this->TokenStorageInterface = $tokenStorage;
    }

    public function getLookup(?Account $account = null, ?int $referenceYear = null): ?RunningAgeGradeLookup
    {
        $account ??= $this->getUser();
        if (! $account instanceof Account || ! $account->knowsGender()) {
            return null;
        }

        $birthYear = $account->getBirthyear();
        $referenceYear ??= (int) AccountLocalDate::fromInstant($account, $this->clock->now())->format('Y');
        if ($birthYear === null || $birthYear >= $referenceYear) {
            return null;
        }

        return new RunningAgeGradeLookup(
            $account->isFemale() ? new FemaleTable() : new MaleTable(),
            $account->isFemale() ? new FemaleTrackTable() : new MaleTrackTable(),
            $referenceYear - $birthYear
        );
    }

    public function getDefaultLookup(): RunningAgeGradeLookup
    {
        return new RunningAgeGradeLookup(new MaleTable(), new MaleTrackTable(), 25);
    }
}

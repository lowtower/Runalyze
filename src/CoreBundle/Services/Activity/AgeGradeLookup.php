<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services\Activity;

use Runalyze\AgeGrade\Lookup;
use Runalyze\AgeGrade\Table\FemaleTable;
use Runalyze\AgeGrade\Table\MaleTable;
use Runalyze\Bundle\CoreBundle\Component\Account\AccountLocalDate;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Services\TokenStorageAwareServiceTrait;
use Runalyze\Profile\Athlete\Gender;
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

    public function getLookup(?Account $account = null, ?int $referenceYear = null): ?Lookup
    {
        $account ??= $this->getUser();
        if (! $account instanceof Account || ! in_array($account->getGender(), [Gender::MALE, Gender::FEMALE], true)) {
            return null;
        }

        $birthYear = $account->getBirthyear();
        $referenceYear ??= (int) AccountLocalDate::fromInstant($account, $this->clock->now())->format('Y');
        if ($birthYear === null || $birthYear >= $referenceYear) {
            return null;
        }

        return new Lookup(
            $account->isFemale() ? new FemaleTable() : new MaleTable(),
            $referenceYear - $birthYear
        );
    }

    public function getDefaultLookup(): Lookup
    {
        return new Lookup(new MaleTable(), 25);
    }
}

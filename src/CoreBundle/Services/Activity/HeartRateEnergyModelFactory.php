<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services\Activity;

use Runalyze\Bundle\CoreBundle\Bridge\Activity\Calculation\HeartRateEnergyModel;
use Runalyze\Bundle\CoreBundle\Component\Date\LocalTime;
use Runalyze\Bundle\CoreBundle\Entity\Training;
use Runalyze\Bundle\CoreBundle\Repository\UserRepository;

class HeartRateEnergyModelFactory
{
    public function __construct(
        private readonly UserRepository $userRepository
    ) {}

    /**
     * @return HeartRateEnergyModel|null null if gender, year of birth or weight of the athlete are unknown
     */
    public function createFor(Training $activity): ?HeartRateEnergyModel
    {
        $account = $activity->getAccount();
        $birthYear = $account->getBirthyear();
        $age = (int) new LocalTime($activity->getTime())->format('Y') - (int) $birthYear;

        if ($birthYear === null || $age <= 0 || ! $account->isMale() && ! $account->isFemale()) {
            return null;
        }

        $weight = $this->userRepository->findWeightAt($account, $activity->getTime());

        return $weight === null ? null : HeartRateEnergyModel::forAthlete($account->getGender(), $weight, $age);
    }
}

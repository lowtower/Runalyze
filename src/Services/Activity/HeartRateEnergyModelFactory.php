<?php

declare(strict_types=1);

namespace App\Services\Activity;

use App\Bridge\Activity\Calculation\HeartRateEnergyModel;
use App\Component\Date\LocalTime;
use App\Entity\Training;
use App\Repository\UserRepository;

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

        if ($birthYear === null || $age <= 0 || ! $account->knowsGender()) {
            return null;
        }

        $weight = $this->userRepository->findWeightAt($account, $activity->getTime());

        return $weight === null ? null : HeartRateEnergyModel::forAthlete($account->getGender(), $weight, $age);
    }
}

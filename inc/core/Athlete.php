<?php

declare(strict_types=1);

namespace Runalyze;

use Runalyze\Bundle\CoreBundle\Component\Account\Gender;

class Athlete
{
    /**
     * @param null|int $maximalHR [bpm]
     * @param null|int $restingHR [bpm]
     */
    public function __construct(
        private readonly ?Gender $gender = null,
        protected ?int $maximalHR = null,
        protected ?int $restingHR = null
    ) {}

    public function gender(): Gender
    {
        return $this->gender ?? Gender::None;
    }

    /**
     * @return null|int [bpm]
     */
    public function maximalHR(): ?int
    {
        return $this->maximalHR;
    }

    /**
     * @return null|int [bpm]
     */
    public function restingHR(): ?int
    {
        return $this->restingHR;
    }

    public function knowsMaximalHeartRate(): bool
    {
        return $this->maximalHR !== null;
    }

    public function knowsRestingHeartRate(): bool
    {
        return $this->restingHR !== null;
    }
}

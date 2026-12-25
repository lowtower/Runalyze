<?php

declare(strict_types=1);

namespace Runalyze;

use Runalyze\Profile\Athlete\Gender;

class Athlete
{
    protected int $Gender;

    /**
     * @param null|int $Gender see \Runalyze\Profile\Athlete\Gender
     * @param null|int $maximalHR [bpm]
     * @param null|int $restingHR [bpm]
     */
    public function __construct(
        ?int $Gender = null,
        protected ?int $maximalHR = null,
        protected ?int $restingHR = null
    ) {
        $this->Gender = $Gender ?: Gender::NONE;
    }

    /**
     * @see \Runalyze\Profile\Athlete\Gender
     */
    public function gender(): int
    {
        return $this->Gender;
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

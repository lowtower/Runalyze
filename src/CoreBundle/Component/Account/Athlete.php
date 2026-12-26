<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Account;

final readonly class Athlete
{
    /**
     * @param int|null $maximalHR [bpm]
     * @param int|null $restingHR [bpm]
     */
    public function __construct(
        public Gender $gender = Gender::None,
        public ?int $maximalHR = null,
        public ?int $restingHR = null
    ) {}
}

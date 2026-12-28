<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

final readonly class DistanceGoal
{
    /**
     * @param ?float $distance [km] null without a goal
     */
    public function __construct(
        public int $sportId,
        public string $sportName,
        public ?float $distance = null
    ) {}
}

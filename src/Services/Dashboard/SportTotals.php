<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

final readonly class SportTotals
{
    public function __construct(
        public string $name,
        public string $icon,
        public ActivityTotals $totals
    ) {}
}

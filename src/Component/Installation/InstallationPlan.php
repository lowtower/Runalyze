<?php

declare(strict_types=1);

namespace App\Component\Installation;

use Symfony\Component\DependencyInjection\Attribute\Exclude;

#[Exclude]
final readonly class InstallationPlan
{
    public function __construct(
        public ?InstallationReport $report,
        public bool $initializeDatabase,
        public bool $setupTransports,
        public bool $createAdministrator,
        public bool $copyHtaccess,
    ) {}

    public function canInstall(): bool
    {
        return $this->report?->canInstall() ?? true;
    }
}

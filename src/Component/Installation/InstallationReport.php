<?php

declare(strict_types=1);

namespace App\Component\Installation;

use Symfony\Component\DependencyInjection\Attribute\Exclude;

#[Exclude]
final readonly class InstallationReport
{
    /**
     * @param list<string> $unwritableDirectories
     */
    public function __construct(
        public bool $supportedPhp,
        public bool $recommendedPhp,
        public ?bool $unusedPrefix,
        public array $unwritableDirectories,
    ) {}

    public function canInstall(): bool
    {
        return $this->supportedPhp && $this->unusedPrefix !== false && $this->unwritableDirectories === [];
    }
}

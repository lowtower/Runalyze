<?php

declare(strict_types=1);

namespace App\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Table(name: 'migration_versions')]
#[ORM\Entity]
class MigrationVersions
{
    #[ORM\Column(name: 'version', type: Types::STRING, length: 191, nullable: false)]
    #[ORM\Id]
    private string $version = '';

    #[ORM\Column(name: 'executed_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $executedAt = null;

    #[ORM\Column(name: 'execution_time', type: Types::INTEGER, nullable: true)]
    private ?int $executionTime = null;

    public function setVersion(string $version): void
    {
        $this->version = $version;
    }

    public function getVersion(): string
    {
        return $this->version;
    }

    public function getExecutedAt(): ?DateTimeImmutable
    {
        return $this->executedAt;
    }

    public function setExecutedAt(?DateTimeImmutable $executedAt): void
    {
        $this->executedAt = $executedAt;
    }

    public function getExecutionTime(): ?int
    {
        return $this->executionTime;
    }

    public function setExecutionTime(?int $executionTime): void
    {
        $this->executionTime = $executionTime;
    }
}

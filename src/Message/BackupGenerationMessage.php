<?php

declare(strict_types=1);

namespace App\Message;

final readonly class BackupGenerationMessage
{
    public function __construct(
        private int $accountId,
        private string $exportType
    ) {}

    public function getAccountId(): int
    {
        return $this->accountId;
    }

    public function getExportType(): string
    {
        return $this->exportType;
    }
}

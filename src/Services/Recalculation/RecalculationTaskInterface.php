<?php

declare(strict_types=1);

namespace App\Services\Recalculation;

use App\Entity\Account;

interface RecalculationTaskInterface
{
    public function setAccount(Account $account): void;

    public function run(): void;

    public function getOrder(): int;
}

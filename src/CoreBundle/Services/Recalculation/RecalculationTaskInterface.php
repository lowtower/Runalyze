<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services\Recalculation;

use Runalyze\Bundle\CoreBundle\Entity\Account;

interface RecalculationTaskInterface
{
    public function setAccount(Account $account): void;

    public function run(): void;

    public function getOrder(): int;
}

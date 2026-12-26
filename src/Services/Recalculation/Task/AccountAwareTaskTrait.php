<?php

namespace App\Services\Recalculation\Task;

use App\Entity\Account;

trait AccountAwareTaskTrait
{
    protected ?Account $Account = null;

    public function setAccount(Account $account): void
    {
        $this->Account = $account;
    }
}

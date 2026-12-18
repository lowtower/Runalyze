<?php

namespace Runalyze\Bundle\CoreBundle\Services\Recalculation\Task;

use Runalyze\Bundle\CoreBundle\Entity\Account;

trait AccountAwareTaskTrait
{
    protected ?Account $Account = null;

    public function setAccount(Account $account): void
    {
        $this->Account = $account;
    }
}

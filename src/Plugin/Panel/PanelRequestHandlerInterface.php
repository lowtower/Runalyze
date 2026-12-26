<?php

declare(strict_types=1);

namespace App\Plugin\Panel;

use App\Entity\Account;
use App\Entity\Plugin;

interface PanelRequestHandlerInterface
{
    /**
     * @param array<string, mixed> $queryParameters
     */
    public function handleRequest(Account $account, Plugin $installation, array $queryParameters): void;
}

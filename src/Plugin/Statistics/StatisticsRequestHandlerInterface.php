<?php

declare(strict_types=1);

namespace App\Plugin\Statistics;

use App\Entity\Account;
use App\Entity\Plugin;
use Symfony\Component\HttpFoundation\InputBag;

interface StatisticsRequestHandlerInterface
{
    /**
     * @param InputBag<covariant string|int|float|bool|null> $query
     */
    public function handleRequest(Account $account, Plugin $installation, InputBag $query): void;
}

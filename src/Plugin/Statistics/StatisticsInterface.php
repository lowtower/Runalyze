<?php

declare(strict_types=1);

namespace App\Plugin\Statistics;

use App\Entity\Account;
use App\Entity\Plugin;
use Symfony\Component\HttpFoundation\InputBag;

interface StatisticsInterface
{
    public function getKey(): string;

    public function getName(): string;

    /**
     * @return string name of a Font Awesome icon for the menu, without the prefix "fa-"
     */
    public function getIcon(): string;

    public function getDescription(?Account $account = null): string;

    public function getTemplate(): string;

    /**
     * @param InputBag<covariant string|int|float|bool|null> $query
     * @return array<string, mixed>
     */
    public function present(Account $account, Plugin $installation, InputBag $query): array;
}

<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Plugin\Statistics;

use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Plugin;
use Symfony\Component\HttpFoundation\InputBag;

interface StatisticsInterface
{
    public function getKey(): string;

    public function getName(): string;

    public function getDescription(?Account $account = null): string;

    public function getTemplate(): string;

    /**
     * @param InputBag<covariant string|int|float|bool|null> $query
     * @return array<string, mixed>
     */
    public function present(Account $account, Plugin $installation, InputBag $query): array;
}

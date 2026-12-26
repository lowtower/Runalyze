<?php

declare(strict_types=1);

namespace App\Plugin\Panel;

use App\Entity\Account;
use App\Entity\Plugin;

interface PanelInterface
{
    public function getKey(): string;

    public function getName(): string;

    public function getDescription(): string;

    public function getTemplate(): string;

    public function shouldReloadAfterTraining(): bool;

    /**
     * @return array<string, mixed>
     */
    public function present(Account $account, Plugin $installation): array;
}

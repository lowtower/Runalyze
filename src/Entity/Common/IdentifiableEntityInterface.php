<?php

declare(strict_types=1);

namespace App\Entity\Common;

interface IdentifiableEntityInterface
{
    public function getId(): ?int;
}

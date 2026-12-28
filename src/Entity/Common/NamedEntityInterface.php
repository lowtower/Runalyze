<?php

declare(strict_types=1);

namespace App\Entity\Common;

interface NamedEntityInterface
{
    public function getName(): string;
}

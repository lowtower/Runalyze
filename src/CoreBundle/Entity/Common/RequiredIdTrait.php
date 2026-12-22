<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Entity\Common;

use LogicException;

trait RequiredIdTrait
{
    abstract public function getId(): ?int;

    /**
     * @throws LogicException if the entity has not been saved yet
     */
    final public function requireId(): int
    {
        return $this->getId() ?? throw new LogicException(sprintf('%s has no id because it has not been saved yet.', self::class));
    }
}

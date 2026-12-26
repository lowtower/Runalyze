<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Value;

/**
 * Difference to a reference value, see `activity/value.html.twig`.
 */
final readonly class SignedDifference
{
    /**
     * @param string $text formatted difference including its sign
     */
    public function __construct(
        public bool $isImprovement,
        public string $text
    ) {}
}

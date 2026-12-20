<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Message;

final readonly class PosterReadyMail
{
    public function __construct(
        public int $accountId,
        public int $state
    ) {}
}

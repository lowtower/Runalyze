<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services\FailedJobs;

final readonly class FailedJob
{
    /**
     * @param ?string $type short class name of the message, null if the message cannot be read
     * @param ?string $queue transport the job was taken from
     */
    public function __construct(
        public string $id,
        public ?string $type,
        public ?int $accountId,
        public ?string $queue,
        public ?int $failedAt,
        public ?string $error,
    ) {}
}

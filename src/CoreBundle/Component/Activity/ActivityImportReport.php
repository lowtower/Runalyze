<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity;

use Closure;

final class ActivityImportReport
{
    /**
     * @var array<string, ActivityImportStatus>
     */
    private array $statuses = [];

    /**
     * @param (Closure(string): void)|null $progress
     */
    public function __construct(
        private readonly ?Closure $progress = null
    ) {}

    public function log(string $message): void
    {
        if ($this->progress instanceof Closure) {
            ($this->progress)($message);
        }
    }

    public function record(string $source, ActivityImportStatus $status): void
    {
        $current = $this->statuses[$source] ?? ActivityImportStatus::Imported;
        if ($current === ActivityImportStatus::Imported || $status === ActivityImportStatus::Failed) {
            $this->statuses[$source] = $status;
        }
    }

    public function statusFor(string $source): ActivityImportStatus
    {
        return $this->statuses[$source] ?? ActivityImportStatus::Failed;
    }
}

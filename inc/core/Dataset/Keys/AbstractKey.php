<?php

declare(strict_types=1);

namespace Runalyze\Dataset\Keys;

use Runalyze\Bundle\CoreBundle\Component\Dataset\AbstractDatasetColumn;
use Runalyze\Dataset\SummaryMode;
use Runalyze\Profile\View\DatasetPrivacyProfile;

abstract class AbstractKey extends AbstractDatasetColumn
{
    /**
     * @return string|list<string>
     */
    abstract public function column(): string|array;

    public function isInDatabase(): bool
    {
        return true;
    }

    public function requiresJoin(): bool
    {
        return false;
    }

    /**
     * The column identifies a shared join so the projection only adds it once.
     *
     * @return array{column: string, join: string, field: string}
     */
    public function joinDefinition(string $tablePrefix): array
    {
        return [
            'column' => '',
            'join' => '',
            'field' => '',
        ];
    }

    public function defaultPrivacy(): int
    {
        return DatasetPrivacyProfile::PUBLIC_KEY;
    }

    public function hasPrivacyOption(): bool
    {
        return true;
    }

    public function summaryMode(): int
    {
        return SummaryMode::NO;
    }

    final public function isShownInSummary(): bool
    {
        return $this->summaryMode() !== SummaryMode::NO;
    }

    public function mustBeShown(): bool
    {
        return false;
    }
}

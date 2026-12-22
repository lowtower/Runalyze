<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Configuration\Category;

use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\DataBrowserMode;
use Runalyze\Configuration\Category\DataBrowser as LegacyDataBrowser;

/**
 * @extends AbstractFormCategory<LegacyDataBrowser>
 */
class DataBrowser extends AbstractFormCategory
{
    /**
     * @return array<string, string>
     */
    public function getDefaultVariables(): array
    {
        return [
            'DB_DISPLAY_MODE' => 'week',
            'DB_SHOW_DATASET_LABELS' => 'true',
            'DB_SHOW_CREATELINK_FOR_DAYS' => 'false',
            'DB_SHOW_ACTIVE_DAYS_ONLY' => 'false',
            'DB_REVERSE_MODE' => 'false',
        ];
    }

    public function showMonth(): bool
    {
        return $this->Variables['DB_DISPLAY_MODE'] === DataBrowserMode::MONTH;
    }

    public function showLabels(): bool
    {
        return $this->Variables['DB_SHOW_DATASET_LABELS'] === 'true';
    }

    public function showCreateLink(): bool
    {
        return $this->Variables['DB_SHOW_CREATELINK_FOR_DAYS'] === 'true';
    }

    public function showActiveDaysOnly(): bool
    {
        return $this->Variables['DB_SHOW_ACTIVE_DAYS_ONLY'] === 'true';
    }

    public function reverseMode(): bool
    {
        return $this->Variables['DB_REVERSE_MODE'] === 'true';
    }

    protected function getLegacyCategoryName(): string
    {
        return LegacyDataBrowser::class;
    }
}

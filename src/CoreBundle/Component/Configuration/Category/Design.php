<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Configuration\Category;

use Runalyze\Configuration\Category\Design as LegacyDesign;

/**
 * @extends AbstractCategory<LegacyDesign>
 */
class Design extends AbstractCategory
{
    /**
     * @return array<string, string>
     */
    public function getDefaultVariables(): array
    {
        return [
            'DESIGN_BG_FILE' => 'runalyze.jpg',
        ];
    }

    protected function getLegacyCategoryName(): string
    {
        return LegacyDesign::class;
    }
}

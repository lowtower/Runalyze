<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Configuration\Category;

use Runalyze\Configuration\Category\Design as LegacyDesign;

/**
 * @extends AbstractFormCategory<LegacyDesign>
 */
class Design extends AbstractFormCategory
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

    public function getBackgroundImage(): string
    {
        return self::backgroundImagePath((string) $this->Variables['DESIGN_BG_FILE']);
    }

    public static function backgroundImagePath(string $file): string
    {
        return 'assets/v2.x/img/backgrounds/' . basename($file);
    }

    protected function getLegacyCategoryName(): string
    {
        return LegacyDesign::class;
    }
}

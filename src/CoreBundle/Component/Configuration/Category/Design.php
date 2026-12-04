<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Configuration\Category;

use Runalyze\Configuration\Category\Design as LegacyDesign;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @extends AbstractCategory<LegacyDesign>
 */
class Design extends AbstractCategory
{
    /**
     * @param array<string, mixed> $variables
     */
    public function __construct(
        array $variables = [],
        ?TranslatorInterface $translator = null
    ) {
        parent::__construct($variables, $translator);
    }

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

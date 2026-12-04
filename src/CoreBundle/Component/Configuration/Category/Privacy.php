<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Configuration\Category;

use Runalyze\Configuration\Category\Privacy as LegacyPrivacy;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @extends AbstractCategory<LegacyPrivacy>
 */
class Privacy extends AbstractCategory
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
            'TRAINING_LIST_PUBLIC' => 'false',
            'TRAINING_LIST_ALL' => 'false',
            'TRAINING_LIST_STATISTICS' => 'false',
            'TRAINING_MAP_PUBLIC_MODE' => 'always',
        ];
    }

    protected function getLegacyCategoryName(): string
    {
        return LegacyPrivacy::class;
    }

    public function isListPublic(): bool
    {
        return $this->Variables['TRAINING_LIST_PUBLIC'] == 'true';
    }

    public function isListShowingAllActivities(): bool
    {
        return $this->Variables['TRAINING_LIST_ALL'] == 'true';
    }

    public function isListWithStatistics(): bool
    {
        return $this->Variables['TRAINING_LIST_STATISTICS'] == 'true';
    }
}

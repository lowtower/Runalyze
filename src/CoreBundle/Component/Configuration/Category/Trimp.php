<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Configuration\Category;

use Symfony\Contracts\Translation\TranslatorInterface;

class Trimp extends AbstractCategory
{
    public function __construct(
        array $variables = [],
        ?TranslatorInterface $translator = null
    ) {
        parent::__construct($variables, $translator);
    }

    public function getDefaultVariables(): array
    {
        return [
            'ATL_DAYS' => '7',
            'CTL_DAYS' => '42',
            'TRIMP_MODEL_IN_PERCENT' => 'true',
            'TSB_IN_PERCENT' => 'false',
        ];
    }

    protected function getLegacyCategoryName(): string
    {
        return \Runalyze\Configuration\Category\Trimp::class;
    }
}

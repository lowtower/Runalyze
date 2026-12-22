<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Configuration\Category;

use Runalyze\Bundle\CoreBundle\Component\VariablesContainerTrait;
use Symfony\Contracts\Translation\TranslatorInterface;

abstract class AbstractCategory
{
    use VariablesContainerTrait;

    /**
     * @param array<string, mixed> $variables
     */
    public function __construct(
        protected readonly TranslatorInterface $translator,
        array $variables = []
    ) {
        $this->Variables = array_merge(
            $this->getDefaultVariables(),
            $variables
        );
    }

    /**
     * @return array<string, string>
     */
    abstract public function getDefaultVariables(): array;
}

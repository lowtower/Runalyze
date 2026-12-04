<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Configuration\Category;

use Runalyze\Bundle\CoreBundle\Component\VariablesContainerTrait;
use Runalyze\Configuration\Category as LegacyCategory;

abstract class AbstractCategory
{
    use VariablesContainerTrait;

    /**
     * @param array<string, mixed> $variables
     */
    public function __construct(array $variables = [])
    {
        $this->Variables = array_merge(
            $this->getDefaultVariables(),
            $variables
        );
    }

    /**
     * @return array<string, string>
     */
    abstract public function getDefaultVariables(): array;

    /**
     * @return class-string<LegacyCategory>
     */
    abstract protected function getLegacyCategoryName(): string;

    public function getLegacyCategory(): LegacyCategory
    {
        $className = $this->getLegacyCategoryName();

        $category = new $className();
        $category->setValues($this->Variables);

        return $category;
    }
}

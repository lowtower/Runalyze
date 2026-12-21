<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Configuration\Category;

use Runalyze\Configuration\Category as LegacyCategory;

/**
 * @template-covariant TLegacy of LegacyCategory
 */
abstract class AbstractFormCategory extends AbstractCategory
{
    /**
     * @return class-string<TLegacy>
     */
    abstract protected function getLegacyCategoryName(): string;

    /**
     * @return TLegacy
     */
    public function getLegacyCategory(): LegacyCategory
    {
        $className = $this->getLegacyCategoryName();

        $category = new $className($this->translator);
        $category->setValues($this->Variables);

        return $category;
    }
}

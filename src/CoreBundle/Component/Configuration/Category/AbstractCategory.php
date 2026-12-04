<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Configuration\Category;

use Runalyze\Bundle\CoreBundle\Component\VariablesContainerTrait;
use Runalyze\Configuration\Category as LegacyCategory;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @template-covariant TLegacy of LegacyCategory
 */
abstract class AbstractCategory
{
    use VariablesContainerTrait;

    private readonly TranslatorInterface $translator;

    /**
     * @param array<string, mixed> $variables
     */
    public function __construct(
        array $variables = [],
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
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

<?php

namespace Runalyze\Bundle\CoreBundle\Component\Configuration\Category;

use Runalyze\Bundle\CoreBundle\Component\VariablesContainerTrait;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

abstract class AbstractCategory
{
    use VariablesContainerTrait;

    private readonly TranslatorInterface $translator;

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
     * @return array ['key' => 'value']
     */
    abstract public function getDefaultVariables(): array;

    abstract protected function getLegacyCategoryName(): string;

    public function getLegacyCategory()
    {
        $className = $this->getLegacyCategoryName();

        $category = new $className($this->translator);
        $category->setValues($this->Variables);

        return $category;
    }
}

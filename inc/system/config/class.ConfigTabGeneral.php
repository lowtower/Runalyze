<?php

/**
 * This file contains class::ConfigTabGeneral
 * @package Runalyze\System\Config
 */

use Runalyze\Bundle\CoreBundle\Services\ReloadFlag;
use Runalyze\Configuration;
use Runalyze\Configuration\Category\General;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @author Hannes Christiansen
 * @package Runalyze\System\Config
 */
class ConfigTabGeneral extends ConfigTab
{
    private readonly TranslatorInterface $translator;

    /**
     * @param array<int, string>|null $sportOptions
     */
    public function __construct(
        ?TranslatorInterface $translator = null,
        private readonly ?array $sportOptions = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        parent::__construct($this->translator);
    }

    /**
     * Set key and title for form
     */
    protected function setKeyAndTitle()
    {
        $this->key = 'config_tab_general';
        $this->title = $this->translator->trans('General settings');
    }

    /**
     * @return \Runalyze\Configuration\Category[]
     */
    private function allCategories(): array
    {
        return [
            Configuration::General($this->translator),
            Configuration::ActivityView($this->translator),
            Configuration::ActivityForm($this->translator),
            Configuration::Design($this->translator),
            Configuration::DataBrowser($this->translator),
            Configuration::VO2max($this->translator),
            Configuration::Trimp($this->translator),
            Configuration::BasicEndurance($this->translator),
        ];
    }

    /**
     * Set all fieldsets and fields
     */
    public function setFieldsetsAndFields(): void
    {
        $IsFirst = true;
        $Categories = $this->allCategories();

        foreach ($Categories as $Category) {
            $Fieldset = $Category instanceof General ? $Category->Fieldset($this->sportOptions) : $Category->Fieldset();

            if ($Fieldset !== null) {
                if ($IsFirst) {
                    $IsFirst = false;
                } else {
                    $Fieldset->setCollapsed();
                }

                $this->Formular->addFieldset($Fieldset);
                $this->Formular->setLayoutForFields(FormularFieldset::$LAYOUT_FIELD_W100);
            }
        }

        $this->Formular->allowOnlyOneOpenedFieldset();
    }

    /**
     * @param array<string, mixed>|null $postData
     */
    public function parsePostData(?array $postData = null): int
    {
        $postData ??= $_POST;
        $flag = ReloadFlag::NONE;
        foreach ($this->allCategories() as $Category) {
            $flag = ReloadFlag::combine($flag, $Category->updateFromPost($postData));
        }

        return $flag;
    }
}

<?php

/**
 * This file contains class::ConfigTabGeneral
 * @package Runalyze\System\Config
 */

use Runalyze\Bundle\CoreBundle\Component\Configuration\GeneralSettingsForm;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Bundle\CoreBundle\Services\ReloadFlag;
use Runalyze\Configuration;
use Runalyze\Configuration\Category;
use Runalyze\Configuration\Category\General;
use Runalyze\Configuration\Fieldset;
use Runalyze\Configuration\Handle;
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
     * @param (Closure(string, string, string): void)|null $persist
     */
    public function __construct(
        ?TranslatorInterface $translator = null,
        private readonly ?array $sportOptions = null,
        ?RunalyzeConfigurationList $configuration = null,
        private readonly ?Closure $persist = null,
        private readonly ?string $csrfToken = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        parent::__construct($this->translator);

        if ($configuration instanceof RunalyzeConfigurationList) {
            foreach ($this->allCategories() as $key => $category) {
                $category->setValues($configuration->getDataForPrefix($key));
            }
        }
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
     * @return array<string, General|Category\ActivityView|Category\ActivityForm|Category\Design|Category\DataBrowser|Category\VO2max|Category\Trimp|Category\BasicEndurance>
     */
    private function allCategories(): array
    {
        return [
            'general' => Configuration::General($this->translator),
            'activity-view' => Configuration::ActivityView($this->translator),
            'activity-form' => Configuration::ActivityForm($this->translator),
            'design' => Configuration::Design($this->translator),
            'data-browser' => Configuration::DataBrowser($this->translator),
            'vo2max' => Configuration::VO2max($this->translator),
            'trimp' => Configuration::Trimp($this->translator),
            'basic-endurance' => Configuration::BasicEndurance($this->translator),
        ];
    }

    /**
     * @return list<Fieldset>
     */
    public function createFieldsets(bool $legacy = true): array
    {
        return new GeneralSettingsForm($this->allCategories(), $this->sportOptions, $this->persist)->createFieldsets($legacy);
    }

    public function setFieldsetsAndFields(): void
    {
        foreach ($this->createFieldsets() as $fieldset) {
            $this->Formular->addFieldset($fieldset);
        }

        if ($this->csrfToken !== null) {
            $this->Formular->addHiddenValue('_token', $this->csrfToken);
        }
    }

    /**
     * @param array<string, bool|int|float|string|null> $settings
     * @param (Closure(Handle): int)|null $processChange
     */
    public function applyValidatedSettings(array $settings, ?Closure $processChange = null): int
    {
        return new GeneralSettingsForm($this->allCategories(), $this->sportOptions, $this->persist)->applyValidatedSettings($settings, $processChange);
    }

    /**
     * @param array<string, mixed>|null $postData
     */
    public function parsePostData(?array $postData = null): int
    {
        $postData ??= $_POST;
        $flag = ReloadFlag::NONE;
        foreach ($this->allCategories() as $Category) {
            $flag = ReloadFlag::combine($flag, $Category->updateFromPost($postData, $this->persist));
        }

        return $flag;
    }
}

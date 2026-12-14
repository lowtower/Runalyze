<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Configuration;

use Closure;
use FormularFieldset;
use Runalyze\Bundle\CoreBundle\Services\ReloadFlag;
use Runalyze\Configuration\Category;
use Runalyze\Configuration\Category\General;
use Runalyze\Configuration\Fieldset;
use Runalyze\Configuration\Handle;

final readonly class GeneralSettingsForm
{
    /**
     * @param array<string, General|Category\ActivityView|Category\ActivityForm|Category\Design|Category\DataBrowser|Category\VO2max|Category\Trimp|Category\BasicEndurance> $categories
     * @param array<int, string>|null $sportOptions
     * @param (Closure(string, string, string): void)|null $persist
     */
    public function __construct(
        private array $categories,
        private ?array $sportOptions = null,
        private ?Closure $persist = null
    ) {}

    /**
     * @param array<int, string> $sportOptions
     * @param Closure(string, string, string): void $persist
     */
    public static function fromConfiguration(RunalyzeConfigurationList $configuration, array $sportOptions, Closure $persist): self
    {
        return new self([
            'general' => $configuration->getGeneral()->getLegacyCategory(),
            'activity-view' => $configuration->getActivityView()->getLegacyCategory(),
            'activity-form' => $configuration->getActivityForm()->getLegacyCategory(),
            'design' => $configuration->getDesign()->getLegacyCategory(),
            'data-browser' => $configuration->getDataBrowser()->getLegacyCategory(),
            'vo2max' => $configuration->getVO2max()->getLegacyCategory(),
            'trimp' => $configuration->getTrimp()->getLegacyCategory(),
            'basic-endurance' => $configuration->getBasicEndurance()->getLegacyCategory(),
        ], $sportOptions, $persist);
    }

    /**
     * @return list<Fieldset>
     */
    public function createFieldsets(bool $legacy = true): array
    {
        $fieldsets = [];
        foreach ($this->categories as $category) {
            $fieldset = $category instanceof General
                ? $category->Fieldset($this->sportOptions, $legacy)
                : $category->Fieldset($legacy);

            if ($fieldset->getId() === '') {
                $fieldset->setId('_legend_' . count($fieldsets));
            }
            if ($fieldsets !== []) {
                $fieldset->setCollapsed();
            }

            if ($legacy) {
                $fieldset->setLayoutForFields(FormularFieldset::$LAYOUT_FIELD_W100);
                $fieldset->allowOnlyOneOpenedFieldset();
            }
            $fieldsets[] = $fieldset;
        }

        return $fieldsets;
    }

    /**
     * @param array<string, bool|int|float|string|null> $settings
     * @param (Closure(Handle): int)|null $processChange
     */
    public function applyValidatedSettings(array $settings, ?Closure $processChange = null): int
    {
        $changedHandles = [];
        $defer = static function (Handle $handle) use (&$changedHandles): int {
            $changedHandles[] = $handle;

            return ReloadFlag::NONE;
        };

        foreach ($this->categories as $category) {
            $category->updateFromValidatedValues($settings, $this->persist, $defer);
        }

        $flag = ReloadFlag::NONE;
        foreach ($changedHandles as $handle) {
            $flag = ReloadFlag::combine($flag, $processChange instanceof Closure ? $processChange($handle) : $handle->processOnchangeEvents());
        }

        return $flag;
    }
}

<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Configuration;

use Closure;
use Runalyze\Bundle\CoreBundle\Services\ReloadFlag;
use Runalyze\Configuration\Category;
use Runalyze\Configuration\Category\General;
use Runalyze\Configuration\Fieldset;
use Runalyze\Configuration\Handle;

final readonly class GeneralSettingsForm
{
    /**
     * @param array<string, General|Category\ActivityView|Category\ActivityForm|Category\Design|Category\DataBrowser|Category\VO2max|Category\Trimp|Category\BasicEndurance> $categories
     * @param array<int, string> $sportOptions
     * @param (Closure(string, string, string): void)|null $persist
     */
    public function __construct(
        private array $categories,
        private array $sportOptions,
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
    public function createFieldsets(): array
    {
        $fieldsets = [];
        foreach ($this->categories as $category) {
            $fieldset = $category instanceof General
                ? $category->Fieldset($this->sportOptions, false)
                : $category->Fieldset(false);

            if ($fieldset->getId() === '') {
                $fieldset->setId('_legend_' . count($fieldsets));
            }
            if ($fieldsets !== []) {
                $fieldset->setCollapsed();
            }

            $fieldsets[] = $fieldset;
        }

        return $fieldsets;
    }

    /**
     * @param array<string, bool|int|float|string|null> $settings
     * @param Closure(Handle): int $processChange
     */
    public function applyValidatedSettings(array $settings, Closure $processChange): int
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
            $flag = ReloadFlag::combine($flag, $processChange($handle));
        }

        return $flag;
    }
}

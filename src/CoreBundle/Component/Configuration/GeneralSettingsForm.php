<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Configuration;

use Closure;

final readonly class GeneralSettingsForm
{
    /**
     * @param list<SettingsFieldset> $fieldsets
     */
    public function __construct(
        public array $fieldsets
    ) {}

    /**
     * @param array<int, string> $sportOptions
     */
    public static function fromConfiguration(RunalyzeConfigurationList $configuration, array $sportOptions): self
    {
        return new self([
            $configuration->getGeneral()->createSettingsFieldset($sportOptions),
            $configuration->getActivityView()->createSettingsFieldset(),
            $configuration->getActivityForm()->createSettingsFieldset(),
            $configuration->getDesign()->createSettingsFieldset(),
            $configuration->getDataBrowser()->createSettingsFieldset(),
            $configuration->getVO2max()->createSettingsFieldset(),
            $configuration->getTrimp()->createSettingsFieldset(),
            $configuration->getBasicEndurance()->createSettingsFieldset(),
        ]);
    }

    /**
     * @return list<SettingsField>
     */
    public function getFields(): array
    {
        return array_merge(...array_column($this->fieldsets, 'fields'));
    }

    /**
     * @param array<string, bool|int|float|string|null> $settings
     * @param Closure(string, string, string): void $persist receives category, key and value of every changed setting
     * @return list<SettingsField> changed fields
     */
    public function applyValidatedSettings(array $settings, Closure $persist): array
    {
        $changedFields = [];
        foreach ($this->fieldsets as $fieldset) {
            foreach ($fieldset->fields as $field) {
                if (! array_key_exists($field->name, $settings) || ! $field->update($settings[$field->name])) {
                    continue;
                }

                $persist($fieldset->category, $field->name, $field->getValue());
                $changedFields[] = $field;
            }
        }

        return $changedFields;
    }
}

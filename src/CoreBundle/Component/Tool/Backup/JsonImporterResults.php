<?php

namespace Runalyze\Bundle\CoreBundle\Component\Tool\Backup;

use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

class JsonImporterResults
{
    private readonly TranslatorInterface $translator;

    public function __construct(
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
    }

    /**
     * @var array<string, array{update: int, delete: int, insert: int}>
     */
    protected array $Results = [];

    public function addUpdates(string $tableName, int $counter): void
    {
        $this->add($tableName, $counter, 'update');
    }

    public function addDeletes(string $tableName, int $counter): void
    {
        $this->add($tableName, $counter, 'delete');
    }

    public function addInserts(string $tableName, int $counter): void
    {
        $this->add($tableName, $counter, 'insert');
    }

    /**
     * @param 'update'|'delete'|'insert' $key
     */
    protected function add(string $tableName, int $counter, string $key): void
    {
        $this->Results[$tableName] ??= [
            'update' => 0,
            'delete' => 0,
            'insert' => 0,
        ];

        $this->Results[$tableName][$key] += $counter;
    }

    /**
     * @param 'update'|'delete'|'insert' $key
     */
    protected function get(string $tableName, string $key): int
    {
        if (isset($this->Results[$tableName])) {
            return $this->Results[$tableName][$key];
        }

        return 0;
    }

    /**
     * Are there results?
     */
    public function hasResultsFor(string $tableName): bool
    {
        if (isset($this->Results[$tableName])) {
            return
                $this->Results[$tableName]['delete'] > 0
                || $this->Results[$tableName]['update'] > 0
                || $this->Results[$tableName]['insert'] > 0
            ;
        }

        return false;
    }

    /**
     * Get complete string
     */
    public function completeString(): string
    {
        $Rows = [];

        foreach ($this->tables() as $tableName => $String) {
            if ($this->hasResultsFor($tableName)) {
                $Rows[] = $this->stringFor($tableName, $String);
            }
        }

        if ($Rows === []) {
            return 'Nothing changed.';
        }

        return implode('<br>', $Rows);
    }

    /**
     * Get result string
     */
    protected function stringFor(string $tableName, string $string): string
    {
        $format = '<strong>%s</strong>: %d deleted, %d updated, %d inserted';

        return sprintf($format, $string, $this->Results[$tableName]['delete'], $this->Results[$tableName]['update'], $this->Results[$tableName]['insert']);
    }

    /**
     * Tables with string
     * @return array<string, string>
     */
    protected function tables(): array
    {
        return [
            'runalyze_conf' => $this->translator->trans('Configuration'),
            'runalyze_dataset' => $this->translator->trans('Dataset'),
            'runalyze_plugin' => $this->translator->trans('Plugin'),
            'runalyze_plugin_conf' => $this->translator->trans('Plugin configuration'),
            'runalyze_sport' => $this->translator->trans('Sports'),
            'runalyze_type' => $this->translator->trans('Activity types'),
            'runalyze_user' => $this->translator->trans('Body data'),
            'runalyze_training' => $this->translator->trans('Activities'),
            'runalyze_trackdata' => $this->translator->trans('Trackdata'),
            'runalyze_swimdata' => $this->translator->trans('Swimdata'),
            'runalyze_route' => $this->translator->trans('Routes'),
            'runalyze_hrv' => $this->translator->trans('HRV data'),
            'runalyze_equipment' => $this->translator->trans('Equipment'),
            'runalyze_equipment_type' => $this->translator->trans('Equipment types'),
            'runalyze_equipment_sport' => $this->translator->trans('Relation: equipment types to sports'),
            'runalyze_equipment_to_sport' => $this->translator->trans('Relation: equipment to sports'),
            'runalyze_activity_equipment' => $this->translator->trans('Relation: equipment to activities'),
            'runalyze_tag' => $this->translator->trans('Tags'),
            'runalyze_activtiy_tag' => $this->translator->trans('Relation: tag to activities'),
            'runalyze_raceresult' => $this->translator->trans('Race results'),
        ];
    }
}

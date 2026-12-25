<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DbalDatasetMetadata;
use Runalyze\Model;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class DbalActivityPresentationDataProvider implements ActivityPresentationDataProvider
{
    private DbalDatasetMetadata $metadata;

    public function __construct(
        private Connection $connection,
        private int $accountId,
        private string $tablePrefix,
        private TranslatorInterface $translator,
        private RunalyzeConfigurationList $configuration
    ) {
        $this->metadata = new DbalDatasetMetadata($this->connection, $this->accountId, $this->tablePrefix);
    }

    public function accountId(): int
    {
        return $this->accountId;
    }

    /**
     * @throws ActivityPresentationNotFoundException
     */
    public function activity(int $activityId): Model\Activity\Entity
    {
        $row = $this->row('training', $activityId);

        if ($row === []) {
            throw new ActivityPresentationNotFoundException('Unknown activity (id = ' . $activityId . ').');
        }

        return new Model\Activity\Entity(
            $row,
            $this->translator,
            $this->configuration->getGeneral()->getTemperatureUnit(),
            $this->configuration->getGeneral()->getDistanceUnitSystem()
        );
    }

    public function trackdata(int $activityId): Model\Trackdata\Entity
    {
        return Model\Trackdata\Entity::fromDatabase($this->row('trackdata', $activityId));
    }

    public function swimdata(int $activityId): Model\Swimdata\Entity
    {
        return Model\Swimdata\Entity::fromDatabase($this->row('swimdata', $activityId));
    }

    public function route(int $routeId): ?Model\Route\Entity
    {
        $row = $this->row('route', $routeId);

        return $row === [] ? null : Model\Route\Entity::fromDatabase($row);
    }

    public function hrv(int $activityId): Model\HRV\Entity
    {
        return Model\HRV\Entity::fromDatabase($this->row('hrv', $activityId));
    }

    public function raceResult(int $activityId): Model\RaceResult\Entity
    {
        return new Model\RaceResult\Entity($this->row('raceresult', $activityId));
    }

    public function sport(int $sportId): Model\Sport\Entity
    {
        return $this->metadata->sport($sportId);
    }

    public function type(int $typeId): Model\Type\Entity
    {
        return $this->metadata->type($typeId);
    }

    /**
     * @return list<Model\Equipment\Entity>
     */
    public function equipmentForActivity(int $activityId): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT e.* FROM `' . $this->tablePrefix . 'activity_equipment` ae'
            . ' INNER JOIN `' . $this->tablePrefix . 'training` t ON t.id = ae.activityid'
            . ' INNER JOIN `' . $this->tablePrefix . 'equipment` e ON e.id = ae.equipmentid AND e.accountid = t.accountid'
            . ' INNER JOIN `' . $this->tablePrefix . 'equipment_type` et ON et.id = e.typeid AND et.accountid = t.accountid'
            . ' WHERE t.id = ? AND t.accountid = ? ORDER BY e.id',
            [$activityId, $this->accountId],
            [ParameterType::INTEGER, ParameterType::INTEGER]
        );

        return array_map(static fn (array $row): Model\Equipment\Entity => new Model\Equipment\Entity($row), $rows);
    }

    public function equipmentType(int $equipmentTypeId): Model\EquipmentType\Entity
    {
        return new Model\EquipmentType\Entity($this->row('equipment_type', $equipmentTypeId));
    }

    /**
     * @return list<Model\Tag\Entity>
     */
    public function tagForActivity(int $activityId): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT tg.* FROM `' . $this->tablePrefix . 'activity_tag` atg'
            . ' INNER JOIN `' . $this->tablePrefix . 'training` t ON t.id = atg.activityid'
            . ' INNER JOIN `' . $this->tablePrefix . 'tag` tg ON tg.id = atg.tagid AND tg.accountid = t.accountid'
            . ' WHERE t.id = ? AND t.accountid = ? ORDER BY tg.id',
            [$activityId, $this->accountId],
            [ParameterType::INTEGER, ParameterType::INTEGER]
        );

        return array_map(static fn (array $row): Model\Tag\Entity => new Model\Tag\Entity($row), $rows);
    }

    /**
     * @param 'training'|'trackdata'|'swimdata'|'route'|'hrv'|'raceresult'|'equipment_type' $table
     * @return array<string, mixed>
     */
    private function row(string $table, int $id): array
    {
        $key = match ($table) {
            'trackdata', 'swimdata', 'hrv' => 'activityid',
            'raceresult' => 'activity_id',
            default => 'id',
        };

        $row = $this->connection->fetchAssociative(
            'SELECT * FROM `' . $this->tablePrefix . $table . '` WHERE `' . $key . '` = ? AND `accountid` = ? LIMIT 1',
            [$id, $this->accountId],
            [ParameterType::INTEGER, ParameterType::INTEGER]
        );

        return $row === false ? [] : $row;
    }
}

<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\ActivityDetails;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\HrvSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\RouteSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\SwimSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\TrackSeries;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DbalDatasetMetadata;
use Runalyze\Bundle\CoreBundle\Component\Sport\SportDetails;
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
    public function activity(int $activityId): ActivityDetails
    {
        $row = $this->row('training', $activityId);

        if ($row === []) {
            throw new ActivityPresentationNotFoundException('Unknown activity (id = ' . $activityId . ').');
        }

        return new ActivityDetails(
            $row,
            $this->translator,
            $this->configuration->getGeneral()->getTemperatureUnit(),
            $this->configuration->getGeneral()->getDistanceUnitSystem()
        );
    }

    public function trackdata(int $activityId): TrackSeries
    {
        return TrackSeries::fromDatabase($this->row('trackdata', $activityId));
    }

    public function swimdata(int $activityId): SwimSeries
    {
        return SwimSeries::fromDatabase($this->row('swimdata', $activityId));
    }

    public function route(int $routeId): ?RouteSeries
    {
        $row = $this->row('route', $routeId);

        return $row === [] ? null : RouteSeries::fromDatabase($row);
    }

    public function hrv(int $activityId): HrvSeries
    {
        return HrvSeries::fromDatabase($this->row('hrv', $activityId));
    }

    public function raceResult(int $activityId): ?RaceResultDetails
    {
        $row = $this->row('raceresult', $activityId);

        return $row === [] ? null : RaceResultDetails::fromRow($row);
    }

    public function sport(int $sportId): SportDetails
    {
        return $this->metadata->sport($sportId);
    }

    public function type(int $typeId): ActivityTypeDetails
    {
        return $this->metadata->type($typeId);
    }

    /**
     * @return list<EquipmentDetails>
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

        return array_map(EquipmentDetails::fromRow(...), $rows);
    }

    public function equipmentTypeName(int $equipmentTypeId): string
    {
        return (string) ($this->row('equipment_type', $equipmentTypeId)['name'] ?? '');
    }

    /**
     * @return list<TagDetails>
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

        return array_map(TagDetails::fromRow(...), $rows);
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

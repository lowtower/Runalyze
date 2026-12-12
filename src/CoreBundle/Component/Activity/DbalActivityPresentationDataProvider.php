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
        return new Model\Trackdata\Entity($this->row('trackdata', $activityId), $this->translator);
    }

    public function swimdata(int $activityId): Model\Swimdata\Entity
    {
        return new Model\Swimdata\Entity($this->row('swimdata', $activityId), $this->translator);
    }

    public function route(int $routeId): ?Model\Route\Entity
    {
        $row = $this->row('route', $routeId);

        return $row === [] ? null : new Model\Route\Entity($row);
    }

    public function hrv(int $activityId): Model\HRV\Entity
    {
        return new Model\HRV\Entity($this->row('hrv', $activityId));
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
     * @param 'training'|'trackdata'|'swimdata'|'route'|'hrv'|'raceresult' $table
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

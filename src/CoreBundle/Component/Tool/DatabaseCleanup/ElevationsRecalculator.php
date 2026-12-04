<?php

namespace Runalyze\Bundle\CoreBundle\Component\Tool\DatabaseCleanup;

use Runalyze\Calculation;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

class ElevationsRecalculator
{
    protected int $NumberOfRoutes = 0;

    /**
     * @var array<int, array{int, int, int}> Route ID to total, ascent and descent in metres.
     */
    protected array $Results = [];

    private readonly TranslatorInterface $translator;

    public function __construct(
        protected \PDO $PDO,
        protected int $AccountID,
        protected string $DatabasePrefix,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
    }

    public function run(): void
    {
        $Query = $this->getQuery();
        $Update = $this->prepareUpdate();

        while ($Data = $Query->fetch()) {
            $Elevation = \Runalyze\Model\Entity::explode($Data['elevations']);
            $Calculator = new Calculation\Elevation\Calculator($Elevation, translator: $this->translator);
            $Calculator->calculate();

            if ($Calculator->totalElevation() != $Data['elevation'] || $Calculator->elevationUp() != $Data['elevation_up']) {
                $Update->bindValue(':id', $Data['id']);
                $Update->bindValue(':elevation', $Calculator->totalElevation());
                $Update->bindValue(':elevation_up', $Calculator->elevationUp());
                $Update->bindValue(':elevation_down', $Calculator->elevationDown());
                $Update->execute();

                $this->NumberOfRoutes++;
            }

            $this->Results[$Data['id']] = [$Calculator->totalElevation(), $Calculator->elevationUp(), $Calculator->elevationDown()];
        }
    }

    protected function prepareUpdate(): \PDOStatement|false
    {
        $Set = [
            '`elevation` = :elevation',
            '`elevation_up` = :elevation_up',
            '`elevation_down` = :elevation_down',
        ];

        $Query = 'UPDATE `' . $this->DatabasePrefix . 'route` SET ' . implode(',', $Set) . ' WHERE `id`=:id AND `accountid`="' . $this->AccountID . '"';

        return $this->PDO->prepare($Query);
    }

    protected function getQuery(): \PDOStatement|false
    {
        return $this->PDO->query(
            'SELECT
                `id`,
                `elevation`,
                `elevation_up`,
                (CASE
                    WHEN  `elevations_corrected` !=  ""
                    THEN  `elevations_corrected`
                    ELSE  `elevations_original`
                END) AS  `elevations`
            FROM `' . $this->DatabasePrefix . 'route`
            WHERE
                `accountid`="' . $this->AccountID . '" AND
                (`elevations_original`!="" OR `elevations_corrected`!="")'
        );
    }

    public function numberOfRoutes(): int
    {
        return $this->NumberOfRoutes;
    }

    /**
     * @return array<int, array{int, int, int}> Route ID to total, ascent and descent in metres.
     */
    public function results(): array
    {
        return $this->Results;
    }
}

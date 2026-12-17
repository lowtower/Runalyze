<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Table;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Model\Trackdata;
use Runalyze\Util\StringReader;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Table: laps
 *
 * @author Hannes Christiansen
 */
class TableLaps extends TableLapsAbstract
{
    private readonly SplitTable $SplitsView;

    public function __construct(
        ActivityPresentationContext $Context,
        TranslatorInterface $translator
    ) {
        parent::__construct($Context, $translator);
        $this->SplitsView = $this->createSplitTable();
    }

    /**
     * Data for the twig template `activity/training_view/table.html.twig`
     *
     * @return array<string, mixed>
     */
    public function templateData(): array
    {
        return $this->SplitsView->templateData();
    }

    private function createSplitTable(): SplitTable
    {
        $Reader = new StringReader($this->Context->activity()->title());
        $Splits = $this->Context->activity()
            ->splits();
        $SplitsView = new SplitTable($Splits, $this->Context->sport()->getSpeedUnit(), $this->translator, $this->Context->viewSettings()->distanceUnitSystem());
        $SplitsView->setDemandedPace($Reader->findDemandedPace());

        if ($this->Context->trackdata()->has(Trackdata\Entity::DISTANCE) && $this->Context->hasRaceResult()) {
            $SplitsView->setHalfsOfCompetition($this->computeHalfs());
        }

        return $SplitsView;
    }

    /**
     * @return list<array{s: float, km: float}>
     */
    protected function computeHalfs(): array
    {
        $Halfs = [];

        $Loop = new Trackdata\Loop($this->Context->trackdata(), $this->translator);
        $Loop->moveToDistance($this->Context->trackdata()->totalDistance() / 2);
        $Halfs[] = $this->halfFromLoop($Loop);

        $Loop->moveToDistance($this->Context->trackdata()->totalDistance());
        $Halfs[] = $this->halfFromLoop($Loop);

        return $Halfs;
    }

    /**
     * @return array{s: float, km: float}
     */
    protected function halfFromLoop(Trackdata\Loop $Loop): array
    {
        return [
            's' => $Loop->difference(Trackdata\Entity::TIME),
            'km' => $Loop->difference(Trackdata\Entity::DISTANCE),
        ];
    }
}

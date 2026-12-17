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
    public function __construct(
        ActivityPresentationContext $Context,
        private readonly TranslatorInterface $translator
    ) {
        parent::__construct($Context);
    }

    protected ?SplitTable $SplitsView = null;

    protected function setCode(): void
    {
        $this->Code = $this->splitsView()->code();
    }

    /**
     * Data for the twig template `activity/training_view/table.html.twig`
     *
     * @return array<string, mixed>
     */
    public function templateData(): array
    {
        return $this->splitsView()->templateData();
    }

    protected function splitsView(): SplitTable
    {
        if (! $this->SplitsView instanceof SplitTable) {
            $Reader = new StringReader($this->Context->activity()->title());

            $Splits = $this->Context->activity()
                ->splits();
            $SplitsView = new SplitTable($Splits, $this->Context->sport()->getSpeedUnit(), $this->translator, $this->Context->viewSettings()->distanceUnitSystem());
            $SplitsView->setDemandedPace($Reader->findDemandedPace());

            if ($this->Context->trackdata()->has(Trackdata\Entity::DISTANCE) && $this->Context->hasRaceResult()) {
                $SplitsView->setHalfsOfCompetition($this->computeHalfs());
            }

            $this->SplitsView = $SplitsView;
        }

        return $this->SplitsView;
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

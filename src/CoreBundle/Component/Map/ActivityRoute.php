<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Map;

use InvalidArgumentException;
use League\Geotools\Geohash\Geohash;
use League\Geotools\Geotools;
use Runalyze\Bundle\CoreBundle\Component\Activity\PaceFormatter;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\Distance;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\Duration;
use Runalyze\Bundle\CoreBundle\Component\Unit\PaceUnit;
use Runalyze\Model\Route\Entity as RouteEntity;
use Runalyze\Model\Route\Loop as RouteLoop;
use Runalyze\Model\Trackdata\Entity as TrackdataEntity;
use Runalyze\Model\Trackdata\Loop as TrackdataLoop;
use Symfony\Contracts\Translation\TranslatorInterface;

class ActivityRoute extends Route
{
    protected RouteEntity $Route;

    protected RouteLoop $RouteLoop;

    protected ?TrackdataLoop $TrackdataLoop = null;

    /**
     * @var list<array{float, float}>
     */
    protected array $Path = [];

    /**
     * @var list<array{float, int}>
     */
    protected array $Info = [];

    /**
     * Distance
     * @var int km or miles
     */
    protected int $Dist = 1;

    protected int $Time = 0;

    /**
     * Pause limit
     * @var float distance in km
     */
    protected float $PauseLimit = 0.05;

    protected int $PauseIndex = 0;

    protected bool $PathShouldBreak = false;

    /**
     * @throws InvalidArgumentException
     */
    public function __construct(
        string $id,
        RouteEntity $route,
        private readonly TranslatorInterface $translator,
        private readonly ActivityMapSettings $settings,
        protected ?TrackdataEntity $Trackdata = null,
        protected bool $addIconsAndInfo = true
    ) {
        parent::__construct($id);

        if (! $route->hasPositionData()) {
            throw new InvalidArgumentException('Route needs position data.');
        }

        $this->Route = $route;

        $this->addOption('options', [
            'color' => '#FF5500',
        ]);

        $this->createRoute();
    }

    protected function createRoute(): void
    {
        $this->prepareLoops();
        $this->findLimitForPauses();
        $this->fillCurrentSegment();

        while ($this->nextStep()) {
            $this->checkForPause();
            $this->fillCurrentSegment();
            $this->checkForDistanceMarker();

            if ($this->PathShouldBreak) {
                $this->addCurrentSegment();
                $this->PathShouldBreak = false;
            }
        }

        $this->addCurrentSegment();
        $this->addStartAndEndIcon();
        $this->defineInfoLabels();
    }

    protected function prepareLoops(): void
    {
        $stepSize = (int) $this->settings->routePrecision->value();

        $this->RouteLoop = new RouteLoop($this->Route);
        $this->RouteLoop->setStepSize($stepSize);

        if (
            $this->Trackdata instanceof TrackdataEntity
            && ($this->Route->num() === $this->Trackdata->num())
            && $this->Trackdata->has(TrackdataEntity::TIME)
        ) {
            $this->TrackdataLoop = new TrackdataLoop($this->Trackdata);
            $this->TrackdataLoop->setStepSize($stepSize);
        }
    }

    /**
     * @phpstan-assert-if-true TrackdataLoop $this->TrackdataLoop
     */
    protected function hasTrackdataLoop(): bool
    {
        return $this->TrackdataLoop instanceof TrackdataLoop;
    }

    protected function nextStep(): bool
    {
        if ($this->hasTrackdataLoop()) {
            $this->TrackdataLoop->nextStep();
        }

        return $this->RouteLoop->nextStep();
    }

    protected function goToIndex(int $index): void
    {
        if ($this->hasTrackdataLoop()) {
            $this->TrackdataLoop->goToIndex($index);
        }

        $this->RouteLoop->goToIndex($index);
    }

    protected function fillCurrentSegment(): void
    {
        /** @var Geohash $geohash */
        $geohash = new Geotools()->geohash()
            ->decode($this->RouteLoop->geohash());
        if ($this->RouteLoop->geohash() === '7zzzzzzzzzzz') {
            return;
        }

        $this->Path[] = [(float) $geohash->getCoordinate()->getLatitude(), (float) $geohash->getCoordinate()->getLongitude()];

        if ($this->addIconsAndInfo && $this->hasTrackdataLoop()) {
            $this->Info[] = [
                $this->TrackdataLoop->distance(),
                $this->TrackdataLoop->time(),
            ];
        }
    }

    protected function defineInfoLabels(): void
    {
        if ($this->addIconsAndInfo && $this->hasTrackdataLoop()) {
            $this->InfoLabels = [
                $this->translator->trans('Distance'),
                $this->translator->trans('Time'),
            ];
            $distanceUnit = $this->settings->distanceUnit;
            $this->InfoFormatters = [
                [
                    'kind' => 'distance',
                    'multiplier' => $distanceUnit->distanceToPreferredUnitFactor(),
                    'unit' => $distanceUnit->distanceUnit(),
                ],
                [
                    'kind' => 'elapsed-time',
                ],
            ];
        }
    }

    protected function checkForDistanceMarker(): void
    {
        if (! $this->addIconsAndInfo || ! $this->hasTrackdataLoop()) {
            return;
        }

        if (round(new Distance($this->translator, $this->TrackdataLoop->distance(), $this->settings->distanceUnit)->valueInPreferredUnit(), 2) >= $this->Dist) {
            $time = $this->TrackdataLoop->time();
            $splitTime = new PaceFormatter(PaceUnit::SecondsPerKilometer)->value($time - $this->Time);

            $Tooltip = sprintf($this->translator->trans('<strong>%s. %s</strong> in %s'), $this->Dist, $this->settings->distanceUnit->distanceUnit(), $splitTime) . '<br>';
            $Tooltip .= sprintf($this->translator->trans('<strong>Time:</strong> %s'), Duration::format($time));

            $this->addMarkerGeohash(
                $this->RouteLoop->geohash(),
                $this->distIcon($this->Dist),
                $Tooltip
            );

            ++$this->Dist;
            $this->Time = $time;
        }
    }

    protected function addStartAndEndIcon(): void
    {
        if (! $this->addIconsAndInfo || $this->isEmpty()) {
            return;
        }

        $this->addMarker(
            $this->Paths[0][0][0],
            $this->Paths[0][0][1],
            $this->startIcon(),
            $this->translator->trans('Start')
        );

        if ($this->hasTrackdataLoop()) {
            $Tooltip = sprintf($this->translator->trans('<strong>Total:</strong> %s'), new Distance($this->translator, $this->TrackdataLoop->distance(), $this->settings->distanceUnit)->string());
            $Tooltip .= '<br>' . sprintf($this->translator->trans('<strong>Time:</strong> %s'), Duration::format($this->TrackdataLoop->time()));
        } else {
            $Tooltip = '';
        }

        $this->addMarkerGeohash(
            $this->RouteLoop->geohash(),
            $this->endIcon(),
            $Tooltip
        );
    }

    protected function addCurrentSegment(): void
    {
        $this->addSegment($this->Path, $this->Info);

        $this->Path = [];
        $this->Info = [];
    }

    protected function findLimitForPauses(): void
    {
        if ($this->Trackdata instanceof TrackdataEntity && $this->Trackdata->has(TrackdataEntity::DISTANCE)) {
            $SecondsForDist = (int) $this->settings->routeBreak->value();
            $AveragePace = $this->Trackdata->totalDistance() > 0 ? $this->Trackdata->totalTime() / $this->Trackdata->totalDistance() : 0;

            if ($AveragePace > 0) {
                $this->PauseLimit = max($this->PauseLimit, $SecondsForDist / $AveragePace);
            }
        }

        $this->PauseLimit *= (int) $this->settings->routePrecision->value();
    }

    protected function checkForPause(): void
    {
        if ($this->Trackdata instanceof TrackdataEntity && $this->Trackdata->hasPauses() && $this->hasTrackdataLoop()) {
            if (
                $this->PauseIndex < $this->Trackdata->pauses()
                    ->count()
                && $this->Trackdata->pauses()[$this->PauseIndex]
                    ->getTimeIndex() <= $this->Trackdata->at($this->TrackdataLoop->index(), TrackdataEntity::TIME)
            ) {
                if ($this->Trackdata->pauses()[$this->PauseIndex]->getTimeIndex() < $this->Trackdata->at($this->TrackdataLoop->index(), TrackdataEntity::TIME)) {
                    $this->handleExactPausePosition();
                } else {
                    $this->addCurrentPauseIcon();
                    $this->PathShouldBreak = true;
                }

                $this->PauseIndex++;
            }
        } elseif (! $this->settings->routeBreak->never() && $this->RouteLoop->calculatedStepDistance() > $this->PauseLimit) {
            $this->addCurrentSegment();
        }
    }

    protected function handleExactPausePosition(): void
    {
        $trackdata = $this->Trackdata;
        $trackdataLoop = $this->TrackdataLoop;

        assert($trackdata instanceof TrackdataEntity && $trackdataLoop instanceof TrackdataLoop);

        $pauseTime = $trackdata->pauses()[$this->PauseIndex]
            ->getTimeIndex();
        $this->goToIndex($this->RouteLoop->index() - $this->RouteLoop->currentStepSize() + 1);

        while ($pauseTime > $trackdata->at($trackdataLoop->index(), TrackdataEntity::TIME)) {
            $this->goToIndex($this->RouteLoop->index() + 1);
        }

        $this->addCurrentPauseIcon();
        $this->fillCurrentSegment();
        $this->addCurrentSegment();

        $this->goToIndex($this->RouteLoop->index() + 1);
    }

    protected function addCurrentPauseIcon(): void
    {
        assert($this->Trackdata instanceof TrackdataEntity);

        $Pause = $this->Trackdata->pauses()[$this->PauseIndex];
        $Index = $this->RouteLoop->index();

        // #TSC: add also pause-index to the tooltip
        $Tooltip = sprintf('<strong>%d.</strong> ' . $this->translator->trans('<strong>Pause</strong> of %s'), $this->PauseIndex + 1, Duration::format($Pause->getDuration()));
        $Tooltip .= '<br>' . sprintf($this->translator->trans('<strong>Distance:</strong> %s'), new Distance($this->translator, (float) $this->Trackdata->at($Index, TrackdataEntity::DISTANCE), $this->settings->distanceUnit)->string());
        $Tooltip .= '<br>' . sprintf($this->translator->trans('<strong>Time:</strong> %s'), Duration::format((int) $this->Trackdata->at($Index, TrackdataEntity::TIME)));

        if ($Pause->hasHeartRateDetails()) {
            $Tooltip .= '<br>' . sprintf($this->translator->trans('<strong>Heart rate:</strong>') . ' ' . $this->translator->trans('%s to %s'), $Pause->getHeartRateAtStart(), $Pause->getHeartRateAtEnd() . ' bpm');
        }

        $this->addMarkerGeohash(
            (string) $this->Route->at($Index, RouteEntity::GEOHASHES),
            $this->pauseIcon(),
            $Tooltip
        );
    }
}

<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Map;

use InvalidArgumentException;
use League\Geotools\Geohash\Geohash;
use League\Geotools\Geotools;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\RouteSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\RouteSeriesLoop;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\TrackSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\TrackSeriesLoop;
use Runalyze\Bundle\CoreBundle\Component\Activity\PaceFormatter;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\Distance;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\Duration;
use Runalyze\Bundle\CoreBundle\Component\Unit\PaceUnit;
use Symfony\Contracts\Translation\TranslatorInterface;

class ActivityRoute extends Route
{
    protected RouteSeries $Route;

    protected RouteSeriesLoop $RouteLoop;

    protected ?TrackSeriesLoop $TrackdataLoop = null;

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
        RouteSeries $route,
        private readonly TranslatorInterface $translator,
        private readonly ActivityMapSettings $settings,
        protected ?TrackSeries $Trackdata = null,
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

        $this->RouteLoop = new RouteSeriesLoop($this->Route);
        $this->RouteLoop->setStepSize($stepSize);

        if (
            $this->Trackdata instanceof TrackSeries
            && ($this->Route->num() === $this->Trackdata->num())
            && $this->Trackdata->has(TrackSeries::TIME)
        ) {
            $this->TrackdataLoop = new TrackSeriesLoop($this->Trackdata);
            $this->TrackdataLoop->setStepSize($stepSize);
        }
    }

    /**
     * @phpstan-assert-if-true TrackSeriesLoop $this->TrackdataLoop
     */
    protected function hasTrackdataLoop(): bool
    {
        return $this->TrackdataLoop instanceof TrackSeriesLoop;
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
        if ($this->Trackdata instanceof TrackSeries && $this->Trackdata->has(TrackSeries::DISTANCE)) {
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
        if ($this->Trackdata instanceof TrackSeries && $this->Trackdata->hasPauses() && $this->hasTrackdataLoop()) {
            if (
                $this->PauseIndex < $this->Trackdata->pauses()
                    ->count()
                && $this->Trackdata->pauses()[$this->PauseIndex]
                    ->getTimeIndex() <= $this->Trackdata->at($this->TrackdataLoop->index(), TrackSeries::TIME)
            ) {
                if ($this->Trackdata->pauses()[$this->PauseIndex]->getTimeIndex() < $this->Trackdata->at($this->TrackdataLoop->index(), TrackSeries::TIME)) {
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

        assert($trackdata instanceof TrackSeries && $trackdataLoop instanceof TrackSeriesLoop);

        $pauseTime = $trackdata->pauses()[$this->PauseIndex]
            ->getTimeIndex();
        $this->goToIndex($this->RouteLoop->index() - $this->RouteLoop->currentStepSize() + 1);

        while ($pauseTime > $trackdata->at($trackdataLoop->index(), TrackSeries::TIME)) {
            $this->goToIndex($this->RouteLoop->index() + 1);
        }

        $this->addCurrentPauseIcon();
        $this->fillCurrentSegment();
        $this->addCurrentSegment();

        $this->goToIndex($this->RouteLoop->index() + 1);
    }

    protected function addCurrentPauseIcon(): void
    {
        assert($this->Trackdata instanceof TrackSeries);

        $Pause = $this->Trackdata->pauses()[$this->PauseIndex];
        $Index = $this->RouteLoop->index();

        // #TSC: add also pause-index to the tooltip
        $Tooltip = sprintf('<strong>%d.</strong> ' . $this->translator->trans('<strong>Pause</strong> of %s'), $this->PauseIndex + 1, Duration::format($Pause->getDuration()));
        $Tooltip .= '<br>' . sprintf($this->translator->trans('<strong>Distance:</strong> %s'), new Distance($this->translator, (float) $this->Trackdata->at($Index, TrackSeries::DISTANCE), $this->settings->distanceUnit)->string());
        $Tooltip .= '<br>' . sprintf($this->translator->trans('<strong>Time:</strong> %s'), Duration::format((int) $this->Trackdata->at($Index, TrackSeries::TIME)));

        if ($Pause->hasHeartRateDetails()) {
            $Tooltip .= '<br>' . sprintf($this->translator->trans('<strong>Heart rate:</strong>') . ' ' . $this->translator->trans('%s to %s'), $Pause->getHeartRateAtStart(), $Pause->getHeartRateAtEnd() . ' bpm');
        }

        $this->addMarkerGeohash(
            (string) $this->Route->at($Index, RouteSeries::GEOHASHES),
            $this->pauseIcon(),
            $Tooltip
        );
    }
}

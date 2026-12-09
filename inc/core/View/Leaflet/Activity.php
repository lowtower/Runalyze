<?php

/**
 * This file contains class::Activity
 * @package Runalyze\View\Leaflet
 */

namespace Runalyze\View\Leaflet;

use League\Geotools\Geohash\Geohash;
use League\Geotools\Geotools;
use Runalyze\Activity\Distance;
use Runalyze\Activity\Duration;
use Runalyze\Bundle\CoreBundle\Component\Activity\PaceFormatter;
use Runalyze\Bundle\CoreBundle\Component\Map\Route as LeafletRoute;
use Runalyze\Configuration;
use Runalyze\Metrics\Velocity\Unit\SecondsPerKilometer;
use Runalyze\Model\Route;
use Runalyze\Model\Trackdata;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Leaflet route for an activity
 *
 * @author Hannes Christiansen
 * @package Runalyze\View\Leaflet
 */
class Activity extends LeafletRoute
{
    /**
     * Route
     */
    protected \Runalyze\Model\Route\Entity $Route;

    /**
     * Route loop
     */
    protected \Runalyze\Model\Route\Loop $RouteLoop;

    /**
     * Trackdata loop
     */
    protected ?\Runalyze\Model\Trackdata\Loop $TrackdataLoop = null;

    /**
     * Path
     */
    protected array $Path = [];

    /**
     * Info
     */
    protected array $Info = [];

    /**
     * Distance
     * @var int km or miles
     */
    protected int $Dist = 1;

    /**
     * Time
     */
    protected int $Time = 0;

    /**
     * Pause limit
     * @var float distance in km
     */
    protected float $PauseLimit = 0.05;

    protected int $PauseIndex = 0;

    protected bool $PathShouldBreak = false;

    private readonly TranslatorInterface $translator;

    /**
     * Construct new route
     * @throws \InvalidArgumentException
     */
    public function __construct(
        string $id,
        Route\Entity $route,
        protected ?\Runalyze\Model\Trackdata\Entity $Trackdata = null,
        protected bool $addIconsAndInfo = true,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        parent::__construct($id);

        if (! $route->hasPositionData()) {
            throw new \InvalidArgumentException('Route needs position data.');
        }

        $this->Route = $route;

        $this->addOption('options', [
            'color' => '#FF5500',
        ]);

        $this->createRoute();
    }

    protected function createRoute()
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

    protected function prepareLoops()
    {
        $stepSize = (int) Configuration::ActivityView($this->translator)->routePrecision()->value();

        $this->RouteLoop = new Route\Loop($this->Route);
        $this->RouteLoop->setStepSize($stepSize);

        if (
            $this->Trackdata instanceof \Runalyze\Model\Trackdata\Entity
            && ($this->Route->num() === $this->Trackdata->num())
            && $this->Trackdata->has(Trackdata\Entity::TIME)
        ) {
            $this->TrackdataLoop = new Trackdata\Loop($this->Trackdata, $this->translator);
            $this->TrackdataLoop->setStepSize($stepSize);
        }
    }

    /**
     * Has trackdata loop?
     */
    protected function hasTrackdataLoop(): bool
    {
        return $this->TrackdataLoop instanceof \Runalyze\Model\Trackdata\Loop;
    }

    protected function nextStep(): bool
    {
        if ($this->hasTrackdataLoop()) {
            $this->TrackdataLoop->nextStep();
        }

        return $this->RouteLoop->nextStep();
    }

    protected function goToIndex(int $index)
    {
        if ($this->hasTrackdataLoop()) {
            $this->TrackdataLoop->goToIndex($index);
        }

        $this->RouteLoop->goToIndex($index);
    }

    protected function fillCurrentSegment()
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

    /**
     * Define labels
     */
    protected function defineInfoLabels()
    {
        if ($this->addIconsAndInfo && $this->hasTrackdataLoop()) {
            $this->InfoLabels = [
                $this->translator->trans('Distance'),
                $this->translator->trans('Time'),
            ];
            $distanceUnit = Configuration::General($this->translator)->distanceUnitSystem();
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

    protected function checkForDistanceMarker()
    {
        if (! $this->addIconsAndInfo || ! $this->hasTrackdataLoop()) {
            return;
        }

        if (round(new Distance($this->TrackdataLoop->distance(), translator: $this->translator)->valueInPreferredUnit(), 2) >= $this->Dist) {
            $time = $this->TrackdataLoop->time();
            $splitTime = new PaceFormatter(new SecondsPerKilometer())->value($time - $this->Time);

            $Tooltip = sprintf($this->translator->trans('<strong>%s. %s</strong> in %s'), $this->Dist, Configuration::General($this->translator)->distanceUnitSystem()->distanceUnit(), $splitTime) . '<br>';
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

    protected function addStartAndEndIcon()
    {
        if (! $this->addIconsAndInfo) {
            return;
        }

        $this->addMarker(
            $this->Paths[0][0][0],
            $this->Paths[0][0][1],
            $this->startIcon(),
            $this->translator->trans('Start')
        );

        if ($this->hasTrackdataLoop()) {
            $Tooltip = sprintf($this->translator->trans('<strong>Total:</strong> %s'), Distance::format($this->TrackdataLoop->distance()));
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

    protected function addCurrentSegment()
    {
        $this->addSegment($this->Path, $this->Info);

        $this->Path = [];
        $this->Info = [];
    }

    protected function findLimitForPauses()
    {
        if ($this->Trackdata instanceof \Runalyze\Model\Trackdata\Entity && $this->Trackdata->has(Trackdata\Entity::DISTANCE)) {
            $SecondsForDist = (int) Configuration::ActivityView($this->translator)->routeBreak()->value();
            $AveragePace = $this->Trackdata->totalDistance() > 0 ? $this->Trackdata->totalTime() / $this->Trackdata->totalDistance() : 0;

            if ($AveragePace > 0) {
                $this->PauseLimit = max($this->PauseLimit, $SecondsForDist / $AveragePace);
            }
        }

        $this->PauseLimit *= (int) Configuration::ActivityView($this->translator)->routePrecision()->value();
    }

    protected function checkForPause()
    {
        if ($this->Trackdata instanceof \Runalyze\Model\Trackdata\Entity && $this->Trackdata->hasPauses() && $this->hasTrackdataLoop()) {
            if (
                $this->PauseIndex < $this->Trackdata->pauses()
                    ->count()
                && $this->Trackdata->pauses()[$this->PauseIndex]
                    ->getTimeIndex() <= $this->Trackdata->at($this->TrackdataLoop->index(), Trackdata\Entity::TIME)
            ) {
                if ($this->Trackdata->pauses()[$this->PauseIndex]->getTimeIndex() < $this->Trackdata->at($this->TrackdataLoop->index(), Trackdata\Entity::TIME)) {
                    $this->handleExactPausePosition();
                } else {
                    $this->addCurrentPauseIcon();
                    $this->PathShouldBreak = true;
                }

                $this->PauseIndex++;
            }
        } elseif (! Configuration::ActivityView($this->translator)->routeBreak()->never() && $this->RouteLoop->calculatedStepDistance() > $this->PauseLimit) {
            $this->addCurrentSegment();
        }
    }

    protected function handleExactPausePosition()
    {
        $this->goToIndex($this->RouteLoop->index() - $this->RouteLoop->currentStepSize() + 1);

        while ($this->Trackdata->pauses()[$this->PauseIndex]->getTimeIndex() > $this->Trackdata->at($this->TrackdataLoop->index(), Trackdata\Entity::TIME)) {
            $this->goToIndex($this->RouteLoop->index() + 1);
        }

        $this->addCurrentPauseIcon();
        $this->fillCurrentSegment();
        $this->addCurrentSegment();

        $this->goToIndex($this->RouteLoop->index() + 1);
    }

    /**
     * Add icon for current pause
     */
    protected function addCurrentPauseIcon()
    {
        $Pause = $this->Trackdata->pauses()[$this->PauseIndex];
        $Index = $this->RouteLoop->index();

        // #TSC: add also pause-index to the tooltip
        $Tooltip = sprintf('<strong>%d.</strong> ' . $this->translator->trans('<strong>Pause</strong> of %s'), $this->PauseIndex + 1, Duration::format($Pause->getDuration()));
        $Tooltip .= '<br>' . sprintf($this->translator->trans('<strong>Distance:</strong> %s'), Distance::format($this->Trackdata->at($Index, Trackdata\Entity::DISTANCE)));
        $Tooltip .= '<br>' . sprintf($this->translator->trans('<strong>Time:</strong> %s'), Duration::format($this->Trackdata->at($Index, Trackdata\Entity::TIME)));

        if ($Pause->hasHeartRateDetails()) {
            $Tooltip .= '<br>' . sprintf($this->translator->trans('<strong>Heart rate:</strong>') . ' ' . $this->translator->trans('%s to %s'), $Pause->getHeartRateAtStart(), $Pause->getHeartRateAtEnd() . ' bpm');
        }

        $this->addMarkerGeohash(
            $this->Route->at($Index, Route\Entity::GEOHASHES),
            $this->pauseIcon(),
            $Tooltip
        );
    }
}

<?php

namespace Runalyze\Calculation\Activity;

use Runalyze\Athlete;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Category\VO2max;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Calculation\Elevation;
use Runalyze\Calculation\Trimp;
use Runalyze\Configuration;
use Runalyze\Context;
use Runalyze\Model;
use Runalyze\Sports\Running\VO2max\EffectiveVO2max;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

class Calculator
{
    private readonly TranslatorInterface $translator;

    public function __construct(
        protected Model\Activity\Entity $Activity,
        protected ?Model\Trackdata\Entity $Trackdata = null,
        protected ?Model\Route\Entity $Route = null,
        ?TranslatorInterface $translator = null,
        private readonly ?RunalyzeConfigurationList $configuration = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
    }

    protected function knowsTrackdata(): bool
    {
        return $this->Trackdata instanceof \Runalyze\Model\Trackdata\Entity;
    }

    protected function knowsRoute(): bool
    {
        return $this->Route instanceof \Runalyze\Model\Route\Entity;
    }

    /**
     * @return string [ml/kg/min]
     */
    public function estimateVO2maxByTime(): string
    {
        $VO2max = new EffectiveVO2max();
        $VO2max->fromPace($this->Activity->distance(), $this->Activity->duration());

        return $VO2max->uncorrectedValue();
    }

    /**
     * @param float|null $distance [km]
     * @return string [ml/kg/min]
     */
    public function estimateVO2maxByHeartRate(?float $distance = null): string
    {
        $distance ??= $this->Activity->distance();
        $heartRateMaximum = $this->configuration?->getMaximalHeartRate() ?? Configuration::Data($this->translator)->HRmax();

        $VO2max = new EffectiveVO2max();
        $VO2max->fromPaceAndHR(
            $distance,
            $this->Activity->duration(),
            $this->Activity->hrAvg() / $heartRateMaximum
        );

        return $VO2max->value();
    }

    /**
     * @return string [ml/kg/min]
     */
    public function estimateVO2maxByHeartRateWithElevation(): string
    {
        if ($this->knowsRoute()) {
            if ($this->Route->elevationUp() > 0 || $this->Route->elevationDown() > 0) {
                return $this->estimateVO2maxByHeartRateWithElevationFor($this->Route->elevationUp(), $this->Route->elevationDown());
            }

            return $this->estimateVO2maxByHeartRateWithElevationFor($this->Route->elevation(), $this->Route->elevation());
        }

        return $this->estimateVO2maxByHeartRateWithElevationFor($this->Activity->elevation(), $this->Activity->elevation());
    }

    public function estimateVO2maxByHeartRateWithElevationFor(?int $up, ?int $down): string
    {
        $configuration = $this->configuration?->getVO2max();

        $Modifier = new Elevation\DistanceModifier(
            $this->Activity->distance(),
            $up,
            $down,
            $configuration instanceof VO2max ? null : Configuration::VO2max($this->translator)
        );

        if ($configuration instanceof VO2max) {
            $Modifier->setCorrectionValues(
                $configuration->getAdditionalDistancePerPositiveElevation(),
                $configuration->getAdditionalDistancePerNegativeElevation()
            );
        }

        return $this->estimateVO2maxByHeartRate($Modifier->correctedDistance());
    }

    public function calculateTrimp(?Athlete $athlete = null, ?int $fallbackHeartRate = null): float
    {
        if ($this->knowsTrackdata() && $this->Trackdata->has(Model\Trackdata\Entity::HEARTRATE)) {
            $Collector = new Trimp\DataCollector($this->Trackdata->heartRate(), $this->Trackdata->time());
            $data = $Collector->result();
        } elseif ($this->Activity->hrAvg() > 0) {
            $data = [
                $this->Activity->hrAvg() => $this->Activity->duration(),
            ];
        } elseif ($fallbackHeartRate !== null) {
            $data = [
                $fallbackHeartRate => $this->Activity->duration(),
            ];
        } else {
            $Factory = Context::Factory($this->translator);

            if ($this->Activity->typeid() > 0) {
                $data = [
                    $Factory->type($this->Activity->typeid())
                        ->hrAvg() => $this->Activity->duration(),
                ];
            } else {
                $data = [
                    $Factory->sport($this->Activity->sportid())
                        ->avgHR() => $this->Activity->duration(),
                ];
            }
        }

        $athlete ??= Context::Athlete($this->translator);

        $Calculator = new Trimp\Calculator($athlete, $data);

        return round($Calculator->value());
    }
}

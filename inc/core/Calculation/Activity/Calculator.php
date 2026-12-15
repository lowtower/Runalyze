<?php

namespace Runalyze\Calculation\Activity;

use Runalyze\Athlete;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityCalculator;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Category\VO2max;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Configuration;
use Runalyze\Context;
use Runalyze\Model;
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
        return new ActivityCalculator($this->Activity)->estimateVO2maxByTime();
    }

    /**
     * @param float|null $distance [km]
     * @return string [ml/kg/min]
     */
    public function estimateVO2maxByHeartRate(?float $distance = null): string
    {
        $heartRateMaximum = $this->configuration?->getMaximalHeartRate() ?? Configuration::Data($this->translator)->HRmax();

        return new ActivityCalculator($this->Activity)->estimateVO2maxByHeartRate($heartRateMaximum, $distance);
    }

    /**
     * @return string [ml/kg/min]
     */
    public function estimateVO2maxByHeartRateWithElevation(): string
    {
        $calculator = new ActivityCalculator($this->Activity, route: $this->knowsRoute() ? $this->Route : null);
        [$up, $down] = $calculator->elevations();

        return $this->estimateVO2maxByHeartRateWithElevationFor($up, $down);
    }

    public function estimateVO2maxByHeartRateWithElevationFor(?int $up, ?int $down): string
    {
        $configuration = $this->configuration?->getVO2max();

        if ($configuration instanceof VO2max) {
            $positiveCorrection = $configuration->getAdditionalDistancePerPositiveElevation();
            $negativeCorrection = $configuration->getAdditionalDistancePerNegativeElevation();
        } else {
            $legacyConfiguration = Configuration::VO2max($this->translator);
            $positiveCorrection = $legacyConfiguration->correctionForPositiveElevation();
            $negativeCorrection = $legacyConfiguration->correctionForNegativeElevation();
        }

        $distance = new ActivityCalculator($this->Activity)->correctedDistance($up, $down, $positiveCorrection, $negativeCorrection);

        return $this->estimateVO2maxByHeartRate($distance);
    }

    public function calculateTrimp(?Athlete $athlete = null, ?int $fallbackHeartRate = null): float
    {
        $calculator = new ActivityCalculator($this->Activity, $this->knowsTrackdata() ? $this->Trackdata : null);

        if ($fallbackHeartRate === null && $calculator->needsFallbackHeartRate()) {
            $factory = Context::Factory($this->translator);
            $fallbackHeartRate = $this->Activity->typeid() > 0
                ? $factory->type($this->Activity->typeid())->hrAvg()
                : $factory->sport($this->Activity->sportid())->avgHR();
        }

        $athlete ??= Context::Athlete($this->translator);

        return $calculator->calculateTrimp($athlete, $fallbackHeartRate ?? 0);
    }
}

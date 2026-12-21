<?php

namespace Runalyze\Calculation;

use League\Geotools\Coordinate\CoordinateInterface;
use Runalyze\Bundle\CoreBundle\Bridge\Activity\Calculation\NightDetector as ActivityNightDetector;
use Runalyze\Model\Activity;
use Runalyze\Model\Route;

class NightDetector
{
    public const float ZENITH = 90.833333333333;

    /**
     * @var ?int null: unknown, 0: at sunlight, 1: at night
     */
    protected ?int $Value = null;

    public function __construct(
        bool|int $timestamp = false,
        ?CoordinateInterface $coordinate = null
    ) {
        if ($timestamp !== false && $coordinate instanceof CoordinateInterface) {
            $this->setFrom($timestamp, $coordinate);
        }
    }

    /**
     * @throws \InvalidArgumentException
     */
    public function setFrom(?int $timestamp, CoordinateInterface $coordinate): self
    {
        if (! is_numeric($timestamp)) {
            throw new \InvalidArgumentException('Provided timestamp must be numerical.');
        }

        $this->Value = (int) ActivityNightDetector::atCoordinate($timestamp, $coordinate);

        return $this;
    }

    public function setFromEntities(Activity\Entity $activity, Route\Entity $route): self
    {
        $startpoint = $route->get(Route\Entity::STARTPOINT);
        $this->Value = ! $route->hasGeohashes() || $startpoint === null || $startpoint === ''
            ? null
            : (int) ActivityNightDetector::atMidpoint(
                $activity->timestamp(),
                round(0.5 * $activity->duration()),
                $startpoint
            );

        return $this;
    }

    public function isKnown(): bool
    {
        return $this->Value !== null;
    }

    public function isNight(): bool
    {
        return $this->Value == 1;
    }

    /**
     * @return ?int null: unknown, 0: at sunlight, 1: at night
     */
    public function value(): ?int
    {
        return $this->Value;
    }
}

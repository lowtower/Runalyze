<?php

/**
 * This file contains class::Humidity
 * @package Runalyze\Data\Weather
 */

namespace Runalyze\Data\Weather;

use Runalyze\Bundle\CoreBundle\Component\Activity\Value\ValueInterface;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @author Hannes Christiansen
 * @author Michael Pohl
 * @package Runalyze\Data\Weather
 */
class Humidity implements ValueInterface
{
    /**
     * Humidity in percent
     */
    protected ?float $Percent;

    private readonly TranslatorInterface $translator;

    /**
     * Construct Humidity
     */
    public function __construct(
        ?float $percent = null,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        $this->set($percent);
    }

    /**
     * Set humidity
     * @param float|null $percent
     * @return \Runalyze\Data\Weather\Humidity $this-reference
     * @throws \InvalidArgumentException
     */
    public function set($percent): self
    {
        if ($percent !== null && (! is_numeric($percent) || $percent < 0 || $percent > 100)) {
            throw new \InvalidArgumentException('Humidity must be a numeric value between 0 and 100.');
        }

        $this->Percent = $percent;

        return $this;
    }

    /**
     * Label for value
     */
    public function label(): string
    {
        return $this->translator->trans('Humidity');
    }

    /**
     * Label for value
     */
    public function unit(): string
    {
        return '&#37;';
    }

    public function value(): ?float
    {
        return $this->Percent;
    }

    /**
     * Format value as string
     */
    public function string(bool $withUnit = true): string
    {
        if ($this->isUnknown()) {
            return '';
        }

        return round($this->Percent) . ($withUnit ? '&nbsp;' . $this->unit() : '');
    }

    /**
     * Humidity is unknown?
     */
    public function isUnknown(): bool
    {
        return $this->Percent === null;
    }
}

<?php

/**
 * This file contains class::BeaufortScale
 * @package Runalyze\Data\Weather
 */

namespace Runalyze\Data\Weather;

use Runalyze\Bundle\CoreBundle\Component\Activity\Value\ValueInterface;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Beaufort scale
 * @author Michael Pohl
 * @see https://en.wikipedia.org/wiki/Beaufort_scale#Modern_scale
 * @package Runalyze\Data\Weather
 */
class BeaufortScale implements ValueInterface
{
    /**
     * @var int[]
     */
    protected array $UpperLimits = [
        1, 6, 12, 20, 29, 39, 50, 62, 75, 89, 103, 118, PHP_INT_MAX,
    ];

    /**
     * Beaufort number
     * @see https://en.wikipedia.org/wiki/Beaufort_scale#Modern_scale
     */
    protected ?int $Bft = null;

    private readonly TranslatorInterface $translator;

    /**
     * Wind condition
     */
    public function __construct(
        ?WindSpeed $windSpeed = null,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        if ($windSpeed instanceof \Runalyze\Data\Weather\WindSpeed) {
            $this->setFromWindSpeed($windSpeed);
        }
    }

    /**
     * @codeCoverageIgnore
     */
    public static function getString(WindSpeed $windSpeed): string
    {
        return new self($windSpeed)->string();
    }

    public static function getShortString(WindSpeed $windSpeed): string
    {
        return new self($windSpeed)->shortString();
    }

    /**
     * Set bft value
     * @param int $bft
     * @return \Runalyze\Data\Weather\BeaufortScale $this-reference
     */
    public function set($bft): self
    {
        $this->Bft = $bft;

        return $this;
    }

    /**
     * Set wind speed
     * @return \Runalyze\Data\Weather\BeaufortScale $this-reference
     */
    public function setFromWindSpeed(WindSpeed $windSpeed): self
    {
        $kmh = $windSpeed->inKilometerPerHour();
        $this->Bft = 0;

        foreach ($this->UpperLimits as $bft => $upperLimit) {
            if ($kmh < $upperLimit) {
                $this->Bft = $bft;

                break;
            }
        }

        return $this;
    }

    public function string(bool $withUnit = true): string
    {
        if ($withUnit) {
            return $this->shortString();
        }

        return (string) $this->Bft;
    }

    /**
     * @codeCoverageIgnore
     */
    public function longString(): string
    {
        return match ($this->Bft) {
            0 => '0 bft (' . $this->translator->trans('Calm') . ')',
            1 => '1 bft (' . $this->translator->trans('Light air') . ')',
            2 => '2 bft (' . $this->translator->trans('Light breeze') . ')',
            3 => '3 bft (' . $this->translator->trans('Gentle breeze') . ')',
            4 => '4 bft (' . $this->translator->trans('Moderate breeze') . ')',
            5 => '5 bft (' . $this->translator->trans('Fresh breeze') . ')',
            6 => '6 bft (' . $this->translator->trans('Strong breeze') . ')',
            7 => '7 bft (' . $this->translator->trans('High wind') . ')',
            8 => '8 bft (' . $this->translator->trans('Fresh gale') . ')',
            9 => '9 bft (' . $this->translator->trans('Strong gale') . ')',
            10 => '10 bft (' . $this->translator->trans('Whole gale') . ')',
            11 => '11 bft (' . $this->translator->trans('Violent storm') . ')',
            12 => '12 bft (' . $this->translator->trans('Hurricane force') . ')',
            default => $this->translator->trans('unknown'),
        };
    }

    public function shortString(): string
    {
        if ($this->isValid()) {
            return $this->Bft . ' bft';
        }

        return '';
    }

    /**
     * Label for value
     * @codeCoverageIgnore
     */
    public function label(): string
    {
        return $this->translator->trans('Beaufort scale');
    }

    /**
     * Label for value
     */
    public function unit(): string
    {
        return 'bft';
    }

    public function value(): ?int
    {
        return $this->Bft;
    }

    public function isValid(): bool
    {
        return is_numeric($this->Bft) && ($this->Bft >= 0) && ($this->Bft < count($this->UpperLimits));
    }
}

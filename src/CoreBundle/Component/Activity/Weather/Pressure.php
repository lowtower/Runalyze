<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Weather;

use InvalidArgumentException;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\ValueInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @author Hannes Christiansen
 * @author Michael Pohl
 */
class Pressure implements ValueInterface
{
    /**
     * @var float [hPa]
     */
    protected ?float $Value = null;

    /**
     * Construct Pressure
     * @param float|null $hectoPascals [hPa]
     */
    public function __construct(
        private readonly TranslatorInterface $translator,
        ?float $hectoPascals = null
    ) {
        $this->set($hectoPascals);
    }

    /**
     * Set Pressure
     * @throws InvalidArgumentException
     */
    public function set(mixed $hectoPascals): self
    {
        if ($hectoPascals !== null && ! is_numeric($hectoPascals)) {
            throw new InvalidArgumentException('Value must be numerical.');
        }

        $this->Value = $hectoPascals === null ? null : (float) $hectoPascals;

        return $this;
    }

    /**
     * Label for value
     */
    public function label(): string
    {
        return $this->translator->trans('Pressure');
    }

    /**
     * Label for value
     */
    public function unit(): string
    {
        return 'hpa';
    }

    /**
     * @return null|float [hPa]
     */
    public function value(): ?float
    {
        return $this->Value;
    }

    /**
     * Format value as string
     */
    public function string(bool $withUnit = true): string
    {
        if ($this->Value === null) {
            return '';
        }

        return round($this->Value) . ($withUnit ? '&nbsp;' . $this->unit() : '');
    }

    /**
     * Pressure is unknown?
     */
    public function isUnknown(): bool
    {
        return $this->Value === null;
    }
}

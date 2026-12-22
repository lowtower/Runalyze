<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Weather;

use InvalidArgumentException;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\ValueInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Wind Degree
 *
 * @author Hannes Christiansen
 * @author Michael
 */
class WindDegree implements ValueInterface
{
    /**
     * Wind Degree
     * @var float|null [°]
     */
    protected ?float $Value = null;

    /**
     * Wind Degree
     */
    public function __construct(
        private readonly TranslatorInterface $translator,
        ?float $degrees = null
    ) {
        $this->set($degrees);
    }

    /**
     * Set wind Degree
     * @throws InvalidArgumentException
     */
    public function set(mixed $degrees): self
    {
        if ($degrees !== null && ! is_numeric($degrees)) {
            throw new InvalidArgumentException('Value must be numeric.');
        }

        $this->Value = $degrees === null ? null : (float) $degrees;

        return $this;
    }

    /**
     * Label for value
     */
    public function label(): string
    {
        return $this->translator->trans('Wind Degree');
    }

    public function unit(): string
    {
        return '&deg;';
    }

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

        return round($this->Value) . ($withUnit ? $this->unit() : '');
    }

    /**
     * Wind Speed is unknown?
     */
    public function isUnknown(): bool
    {
        return $this->Value === null;
    }
}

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
class Humidity implements ValueInterface
{
    /**
     * Humidity in percent
     */
    protected ?float $Percent;

    /**
     * Construct Humidity
     */
    public function __construct(
        private readonly TranslatorInterface $translator,
        ?float $percent = null
    ) {
        $this->set($percent);
    }

    /**
     * Set humidity
     * @throws InvalidArgumentException
     */
    public function set(mixed $percent): self
    {
        if ($percent !== null && (! is_numeric($percent) || $percent < 0 || $percent > 100)) {
            throw new InvalidArgumentException('Humidity must be a numeric value between 0 and 100.');
        }

        $this->Percent = $percent === null ? null : (float) $percent;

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
        if ($this->Percent === null) {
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

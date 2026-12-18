<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Value;

use Runalyze\Activity\ValueInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @author Hannes Christiansen
 */
class VerticalRatio implements ValueInterface
{
    public static function format(int $permille, bool $withUnit = true): string
    {
        if ($permille > 0) {
            return number_format($permille / 10, 1, '.', '') . ($withUnit ? '&nbsp;%' : '');
        }

        return '';
    }

    /**
     * @param int $Permille [%o]
     */
    public function __construct(
        private readonly TranslatorInterface $translator,
        protected int $Permille = 0
    ) {}

    public function label(): string
    {
        return $this->translator->trans('Vertical ratio');
    }

    public function unit(): string
    {
        return '%';
    }

    public function set(mixed $permille): self
    {
        $this->Permille = (int) $permille;

        return $this;
    }

    /**
     * @param float $percent [%]
     */
    public function setPercent(float $percent): self
    {
        $this->Permille = (int) round(10 * $percent);

        return $this;
    }

    /**
     * @return int [%o]
     */
    public function value(): int
    {
        return $this->Permille;
    }

    /**
     * @return float [%]
     */
    public function inPercent(): float
    {
        return $this->Permille / 10;
    }

    public function string(bool $withUnit = true): string
    {
        return self::format($this->Permille, $withUnit);
    }
}

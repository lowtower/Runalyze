<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Value;

use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\EnergyUnit;
use Runalyze\Bundle\CoreBundle\Component\Unit\EnergyUnit as EnergyConversionUnit;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @author Hannes Christiansen <hannes@runalyze.de>
 * @author Michael Pohl <michael@runalyze.de>
 */
class Energy implements ValueInterface
{
    /**
     * Energy [kcal]
     */
    protected int $Energy;

    protected EnergyUnit $PreferredUnit;

    /**
     * @param float $energy [kcal]
     */
    public static function format(float $energy, bool $withUnit = true): string
    {
        return self::formatKcal((int) round($energy), $withUnit);
    }

    /**
     * @param ?float $energy [kcal]
     */
    public function __construct(
        private readonly TranslatorInterface $translator,
        ?float $energy = 0,
        ?EnergyUnit $preferredUnit = null
    ) {
        $this->PreferredUnit = $preferredUnit ?? new EnergyUnit($this->translator);

        $this->set($energy ?? 0);
    }

    public function label(): string
    {
        return $this->translator->trans('Energy');
    }

    public function unit(): string
    {
        return $this->PreferredUnit->unit();
    }

    public function set(mixed $energy): self
    {
        $this->Energy = (int) round((float) $energy);

        return $this;
    }

    /**
     * @param float $energy [kj]
     */
    public function setKJ(float $energy): self
    {
        $this->Energy = (int) round(EnergyConversionUnit::Kilojoules->toBaseUnit($energy));

        return $this;
    }

    /**
     * @param float $energy [mixed unit]
     */
    public function setInPreferredUnit(float $energy): self
    {
        if ($this->PreferredUnit->isKJ()) {
            $this->setKJ($energy);
        } else {
            $this->set($energy);
        }

        return $this;
    }

    public function string(bool $withUnit = true): string
    {
        if ($this->PreferredUnit->isKJ()) {
            return $this->stringKJ($withUnit);
        }

        return $this->stringKcal($withUnit);
    }

    /**
     * @return int [kcal]
     */
    public function value(): int
    {
        return $this->Energy;
    }

    /**
     * @return int [kcal]
     */
    public function kcal(): int
    {
        return $this->Energy;
    }

    /**
     * @return int [kj]
     */
    public function kj(): int
    {
        return (int) round(EnergyConversionUnit::Kilojoules->fromBaseUnit($this->Energy));
    }

    /**
     * @return int [mixed unit]
     */
    public function valueInPreferredUnit(): int
    {
        if ($this->PreferredUnit->isKJ()) {
            return $this->kj();
        }

        return $this->kcal();
    }

    public function stringKcal(bool $withUnit = true): string
    {
        return self::formatKcal($this->Energy, $withUnit);
    }

    private static function formatKcal(int $energy, bool $withUnit): string
    {
        return number_format($energy, 0, '.', '') . ($withUnit ? "\u{A0}" . EnergyUnit::KCAL : '');
    }

    public function stringKJ(bool $withUnit = true): string
    {
        return number_format($this->kj(), 0, '.', '') . ($withUnit ? "\u{A0}" . EnergyUnit::KJ : '');
    }
}

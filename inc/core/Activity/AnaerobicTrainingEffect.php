<?php

/**
 * This file contains class::AnaerobicTrainingEffect
 * @package Runalyze\Activity
 */

namespace Runalyze\Activity;

use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Training Effect
 *
 * @see https://www.firstbeat.com/en/consumer-products/features/#training-effect
 * @package Runalyze\Activity
 */
class AnaerobicTrainingEffect implements ValueInterface
{
    public const float LOWER_LIMIT = 0.0;

    public const float UPPER_LIMIT = 5.0;

    public const int DECIMALS = 1;

    protected ?float $Value = null;

    /**
     * @throws \InvalidArgumentException
     */
    public static function format(mixed $value): string
    {
        return self::formatValue(self::normalizeValue($value));
    }

    private readonly TranslatorInterface $translator;

    /**
     * @throws \InvalidArgumentException
     */
    public function __construct(
        mixed $value = null,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        $this->set($value);
    }

    public function label(): string
    {
        // #TSC: this label is shown on the statistic heart-rate "box"
        return $this->translator->trans('Anaerob Training Effect');
    }

    public function unit(): string
    {
        return '';
    }

    /**
     * Set training effect
     *
     * @throws \InvalidArgumentException
     */
    public function set(mixed $value): self
    {
        $this->Value = self::normalizeValue($value);

        return $this;
    }

    /**
     * @throws \InvalidArgumentException
     */
    private static function normalizeValue(mixed $value): ?float
    {
        if ($value === null) {
            return null;
        }

        if (is_string($value)) {
            $value = str_replace(',', '.', trim($value));
        }

        if (! is_numeric($value)) {
            throw new \InvalidArgumentException('Anaerobic Training Effect must be numeric.');
        }

        $value = (float) $value;

        if (is_nan($value) || $value < self::LOWER_LIMIT || $value > self::UPPER_LIMIT) {
            throw new \InvalidArgumentException(sprintf('Anaerobic Training Effect must be between %s and %s.', self::LOWER_LIMIT, self::UPPER_LIMIT));
        }

        return $value;
    }

    /**
     * Format training effect as string
     */
    public function string(bool $withUnit = true): string
    {
        if (! $this->isKnown()) {
            return '';
        }

        return self::formatValue($this->Value);
    }

    private static function formatValue(?float $value): string
    {
        return $value === null ? '' : number_format($value, self::DECIMALS);
    }

    public function value(): ?float
    {
        return $this->Value;
    }

    public function numericValue(): float
    {
        return ($this->isKnown()) ? $this->Value : 0.0;
    }

    public function isKnown(): bool
    {
        return $this->Value !== null;
    }

    public function level(): ?int
    {
        if (! $this->isKnown()) {
            return null;
        }

        return TrainingEffectLevel::levelFor($this->Value);
    }

    public function shortDescription(): string
    {
        if (! $this->isKnown()) {
            return '';
        }

        return TrainingEffectLevel::label($this->level(), $this->translator);
    }

    public function description(): string
    {
        if (! $this->isKnown()) {
            return '';
        }

        return TrainingEffectLevel::description($this->level(), $this->translator);
    }
}

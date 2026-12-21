<?php

/**
 * This file contains class::SelfEvaluationPerceivedEffort
 * @package Runalyze\Activity
 */

namespace Runalyze\Activity;

use Runalyze\Common\Enum\AbstractEnum;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Enum for LapIntensity which represents the intensitiy of one lap.
 * In normal cases only ACTIVE exists. In swim cases or manual edit activities can have a REST.
 * In cases of Garmins trainings other cases are possible.
 *
 * Keep the intensity values used by assets/modules/activity-form.mjs in sync with this enum.
 * #TSC
 *
 * @package Runalyze\Activity
 */
class LapIntensity extends AbstractEnum
{
    /**
     * For compatibility reasons active has an empty value.
     */
    private const string ACTIVE = '';

    private const string REST = 'R';

    private const string WARMUP = 'W';

    private const string COOLDOWN = 'C';

    private const string RECOVERY = 'Y';

    private const string INTERVAL = 'I';

    private const string OTHER = 'O';

    private static ?LapIntensity $INST_ACTIVE = null;

    private static ?LapIntensity $INST_REST = null;

    public function __construct(
        private readonly string $Value
    ) {}

    public function getValue(): string
    {
        return $this->Value;
    }

    public function isActive(): bool
    {
        return $this->Value === self::ACTIVE;
    }

    public function isNotRest(): bool
    {
        return ! $this->isRest();
    }

    public function isRest(): bool
    {
        return $this->Value === self::REST;
    }

    public function isEqualTo(self $other): bool
    {
        return $this->Value === $other->getValue();
    }

    /**
     * Converts the value from the FIT file to an enum.
     * See com.garmin.fit.Intensity
     *
     * @return ?LapIntensity internal enum
     * @throws \InvalidArgumentException
     */
    public static function fromFitToEnum(float $fitValue): ?self
    {
        if ($fitValue < 0.0 || $fitValue > 6.0) {
            throw new \InvalidArgumentException(sprintf('Provided workout_step intensity %s is invalid.', $fitValue));
        }

        return match ((int) $fitValue) {
            0 => self::getInstanceActive(),
            1 => self::getInstanceRest(),
            2 => new self(self::WARMUP),
            3 => new self(self::COOLDOWN),
            4 => new self(self::RECOVERY),
            5 => new self(self::INTERVAL),
            6 => new self(self::OTHER),
        };
    }

    /**
     * Get all LapIntensity.
     * @return list<self>
     */
    public static function getAll(): array
    {
        $r = [];
        for ($i = 0; $i <= 6; $i++) {
            $r[] = self::fromFitToEnum($i);
        }

        return $r;
    }

    /**
     * Converts the one chare value to an enum.
     */
    public static function fromValue(string $value): ?self
    {
        if (self::isValidValue($value)) {
            return new self($value);
        }

        return null;
    }

    public function getLabel(): string
    {
        return $this->getLabelMessage()->getMessage();
    }

    public function getTranslatedLabel(TranslatorInterface $translator): string
    {
        return $this->getLabelMessage()->trans($translator);
    }

    private function getLabelMessage(): TranslatableMessage
    {
        return match ($this->Value) {
            '' => new TranslatableMessage('Active'),
            'R' => new TranslatableMessage('Rest'),
            'W' => new TranslatableMessage('Warmup'),
            'C' => new TranslatableMessage('Cooldown'),
            'Y' => new TranslatableMessage('Recovery'),
            'I' => new TranslatableMessage('Interval'),
            'O' => new TranslatableMessage('Other'),
            default => new TranslatableMessage('Unknown'),
        };
    }

    /**
     * Gets a ACTIVE.
     */
    public static function getInstanceActive(): self
    {
        self::$INST_ACTIVE ??= new self(self::ACTIVE);

        return self::$INST_ACTIVE;
    }

    /**
     * Gets a REST.
     */
    public static function getInstanceRest(): self
    {
        self::$INST_REST ??= new self(self::REST);

        return self::$INST_REST;
    }

    /**
     * Gets a RECOVERY.
     */
    public static function getInstanceRecovery(): self
    {
        return new self(self::RECOVERY);
    }
}

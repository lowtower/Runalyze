<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Cadence;

use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Cadence unit
 *
 * @author Hannes Christiansen
 */
class Unit
{
    public function __construct(
        private readonly TranslatorInterface $translator
    ) {}

    public const int GENERAL = 1;

    public const int RUNNING = 2;

    /**
     * @return array<int, int>
     */
    public static function completeList(): array
    {
        return [
            self::GENERAL,
            self::RUNNING,
        ];
    }

    /**
     * Create cadence
     * @param int $identifier a class constant
     */
    public function get(int $identifier, int $value = 0): AbstractCadence
    {
        return match ($identifier) {
            self::RUNNING => new Running($this->translator, $value),
            default => new General($this->translator, $value),
        };
    }
}

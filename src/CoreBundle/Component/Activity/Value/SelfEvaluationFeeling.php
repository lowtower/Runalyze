<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Value;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

enum SelfEvaluationFeeling: int implements TranslatableInterface
{
    case VeryWeak = 1;
    case Weak = 2;
    case Normal = 3;
    case Strong = 4;
    case VeryStrong = 5;

    /**
     * @param int $value 0 to 100 in steps of 25 or already 1 to 5
     */
    public static function tryFromFit(int $value): ?self
    {
        return match ($value) {
            0 => self::VeryWeak,
            25 => self::Weak,
            50 => self::Normal,
            75 => self::Strong,
            100 => self::VeryStrong,
            default => self::tryFrom($value),
        };
    }

    public function emoji(): string
    {
        return match ($this) {
            self::VeryWeak => '😞',
            self::Weak => '😦',
            self::Normal => '😐',
            self::Strong => '🙂',
            self::VeryStrong => '😀',
        };
    }

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return match ($this) {
            self::VeryWeak => $translator->trans('Very weak', locale: $locale),
            self::Weak => $translator->trans('Weak', locale: $locale),
            self::Normal => $translator->trans('Normal', locale: $locale),
            self::Strong => $translator->trans('Strong', locale: $locale),
            self::VeryStrong => $translator->trans('Very strong', locale: $locale),
        };
    }
}

<?php

declare(strict_types=1);

namespace Runalyze\Profile\Athlete;

use Runalyze\Common\Enum\AbstractEnum;
use Runalyze\Util\InterfaceChoosable;
use Symfony\Contracts\Translation\TranslatorInterface;

class Gender extends AbstractEnum implements InterfaceChoosable
{
    public const int NONE = 0;

    public const int MALE = 1;

    public const int FEMALE = 2;

    /**
     * @param int $id id from internal enum
     */
    public static function stringFor(TranslatorInterface $translator, int $id): string
    {
        return match ($id) {
            self::NONE => $translator->trans('not set'),
            self::MALE => $translator->trans('male'),
            self::FEMALE => $translator->trans('female'),
            default => throw new \InvalidArgumentException('Invalid gender id "' . $id . '".'),
        };
    }

    /**
     * @return array<string, int>
     */
    public static function getChoices(?TranslatorInterface $translator = null): array
    {
        return [
            self::stringFor($translator, self::NONE) => self::NONE,
            self::stringFor($translator, self::MALE) => self::MALE,
            self::stringFor($translator, self::FEMALE) => self::FEMALE,
        ];
    }
}

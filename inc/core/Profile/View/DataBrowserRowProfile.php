<?php

declare(strict_types=1);

namespace Runalyze\Profile\View;

use InvalidArgumentException;
use Runalyze\Common\Enum\AbstractEnum;
use Runalyze\Util\InterfaceChoosable;
use Symfony\Contracts\Translation\TranslatorInterface;

class DataBrowserRowProfile extends AbstractEnum implements InterfaceChoosable
{
    public const int COMPLETE_ROW = 0;

    public const int ONLY_ICON = 1;

    public const int INHERIT_FROM_PARENT = 2;

    /**
     * @throws InvalidArgumentException if $id does not match a known enum value
     */
    public static function stringFor(TranslatorInterface $translator, int $id): string
    {
        return match ($id) {
            self::COMPLETE_ROW => $translator->trans('complete row'),
            self::ONLY_ICON => $translator->trans('only icon'),
            self::INHERIT_FROM_PARENT => $translator->trans('Inherit from sport'),
            default => throw new InvalidArgumentException('Invalid databrowser row id "' . $id . '".'),
        };
    }

    /**
     * @return array<string, int>
     */
    public static function getChoices(?TranslatorInterface $translator = null): array
    {
        return [
            self::stringFor($translator, self::COMPLETE_ROW) => self::COMPLETE_ROW,
            self::stringFor($translator, self::ONLY_ICON) => self::ONLY_ICON,
            self::stringFor($translator, self::INHERIT_FROM_PARENT) => self::INHERIT_FROM_PARENT,
        ];
    }

    /**
     * @return array<string, int>
     */
    public static function getChoicesWithoutParent(TranslatorInterface $translator): array
    {
        return [
            self::stringFor($translator, self::COMPLETE_ROW) => self::COMPLETE_ROW,
            self::stringFor($translator, self::ONLY_ICON) => self::ONLY_ICON,
        ];
    }
}

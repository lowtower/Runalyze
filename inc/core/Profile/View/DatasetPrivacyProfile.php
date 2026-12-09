<?php

declare(strict_types=1);

namespace Runalyze\Profile\View;

use Runalyze\Common\Enum\AbstractEnum;
use Runalyze\Translation\TranslatorRegistry;
use Runalyze\Util\InterfaceChoosable;
use Symfony\Contracts\Translation\TranslatorInterface;

class DatasetPrivacyProfile extends AbstractEnum implements InterfaceChoosable
{
    public const int PRIVATE_KEY = 0;

    public const int PUBLIC_KEY = 1;

    /**
     * @param int $id id from internal enum
     */
    public static function stringFor(TranslatorInterface $translator, $id): string
    {
        return match ($id) {
            self::PRIVATE_KEY => $translator->trans('private'),
            self::PUBLIC_KEY => $translator->trans('public'),
            default => throw new \InvalidArgumentException('Invalid databrowser row id "' . $id . '".'),
        };
    }

    public static function getChoices(?TranslatorInterface $translator = null): array
    {
        $translator ??= TranslatorRegistry::translator();

        return [
            self::stringFor($translator, self::PRIVATE_KEY) => self::PRIVATE_KEY,
            self::stringFor($translator, self::PUBLIC_KEY) => self::PUBLIC_KEY,
        ];
    }
}

<?php

declare(strict_types=1);

namespace Runalyze\Profile\View;

use InvalidArgumentException;
use Runalyze\Common\Enum\AbstractEnum;
use Symfony\Contracts\Translation\TranslatorInterface;

class DatasetPrivacyProfile extends AbstractEnum
{
    public const int PRIVATE_KEY = 0;

    public const int PUBLIC_KEY = 1;

    /**
     * @throws InvalidArgumentException
     */
    public static function stringFor(TranslatorInterface $translator, int $id): string
    {
        return match ($id) {
            self::PRIVATE_KEY => $translator->trans('private'),
            self::PUBLIC_KEY => $translator->trans('public'),
            default => throw new InvalidArgumentException('Invalid databrowser row id "' . $id . '".'),
        };
    }

    /**
     * @return array<string, int>
     */
    public static function getChoices(TranslatorInterface $translator): array
    {
        return [
            self::stringFor($translator, self::PRIVATE_KEY) => self::PRIVATE_KEY,
            self::stringFor($translator, self::PUBLIC_KEY) => self::PUBLIC_KEY,
        ];
    }
}

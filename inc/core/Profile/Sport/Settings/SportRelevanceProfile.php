<?php

declare(strict_types=1);

namespace Runalyze\Profile\Sport\Settings;

use Runalyze\Common\Enum\AbstractEnum;
use Runalyze\Util\InterfaceChoosable;
use Symfony\Contracts\Translation\TranslatorInterface;

class SportRelevanceProfile extends AbstractEnum implements InterfaceChoosable
{
    public const int ALTERNATIVE_SPORT = 0;

    public const int MAIN_SPORT = 1;

    /**
     * @param int $id id from internal enum
     */
    public static function stringFor(TranslatorInterface $translator, $id): string
    {
        return match ($id) {
            self::ALTERNATIVE_SPORT => $translator->trans('Alternative sport'),
            self::MAIN_SPORT => $translator->trans('Main Sport'),
            default => throw new \InvalidArgumentException('Invalid sport relevance id "' . $id . '".'),
        };
    }

    /**
     * @return array<string, int>
     */
    public static function getChoices(?TranslatorInterface $translator = null): array
    {
        return [
            self::stringFor($translator, self::ALTERNATIVE_SPORT) => self::ALTERNATIVE_SPORT,
            self::stringFor($translator, self::MAIN_SPORT) => self::MAIN_SPORT,
        ];
    }
}

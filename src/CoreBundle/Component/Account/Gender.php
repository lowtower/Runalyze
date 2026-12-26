<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Account;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

enum Gender: int implements TranslatableInterface
{
    case None = 0;
    case Male = 1;
    case Female = 2;

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return match ($this) {
            self::None => $translator->trans('not set', locale: $locale),
            self::Male => $translator->trans('male', locale: $locale),
            self::Female => $translator->trans('female', locale: $locale),
        };
    }
}

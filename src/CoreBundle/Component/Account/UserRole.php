<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Account;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

enum UserRole: int implements TranslatableInterface
{
    case User = 1;
    case Admin = 2;

    public function securityRole(): string
    {
        return match ($this) {
            self::User => 'ROLE_USER',
            self::Admin => 'ROLE_ADMIN',
        };
    }

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return match ($this) {
            self::User => $translator->trans('User', locale: $locale),
            self::Admin => $translator->trans('Administrator', locale: $locale),
        };
    }
}

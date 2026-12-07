<?php

declare(strict_types=1);

namespace Runalyze\Tests\Fake;

use Symfony\Contracts\Translation\TranslatorInterface;

final class FakeTranslator implements TranslatorInterface
{
    /**
     * @param array<string, mixed> $parameters
     */
    public function trans(string $id, array $parameters = [], ?string $domain = null, ?string $locale = null): string
    {
        return strtr($id, array_combine(
            array_map(static fn (string $key): string => '%' . $key . '%', array_keys($parameters)),
            array_map(static fn (mixed $value): string => (string) $value, $parameters)
        ));
    }

    public function getLocale(): string
    {
        return 'en';
    }
}

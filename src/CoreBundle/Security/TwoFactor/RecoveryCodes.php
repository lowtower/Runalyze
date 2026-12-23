<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Security\TwoFactor;

use Random\Randomizer;
use SensitiveParameter;

final class RecoveryCodes
{
    public const int NUMBER_OF_CODES = 10;

    /**
     * Without characters that are easily confused.
     */
    private const string ALPHABET = 'abcdefghjkmnpqrstuvwxyz23456789';

    private const int LENGTH = 16;

    private const int GROUP_LENGTH = 4;

    /**
     * @return list<string>
     */
    public static function generate(): array
    {
        $randomizer = new Randomizer();

        return array_map(
            static fn (): string => implode('-', str_split(
                $randomizer->getBytesFromString(self::ALPHABET, self::LENGTH),
                self::GROUP_LENGTH
            )),
            range(1, self::NUMBER_OF_CODES)
        );
    }

    /**
     * The codes are random and long enough to make a slow password hash unnecessary.
     */
    public static function hash(#[SensitiveParameter] string $code): string
    {
        return hash('sha256', strtolower((string) preg_replace('/[\s-]+/', '', $code)));
    }

    /**
     * @param list<string> $codes
     *
     * @return list<string>
     */
    public static function hashAll(#[SensitiveParameter] array $codes): array
    {
        return array_map(self::hash(...), $codes);
    }
}

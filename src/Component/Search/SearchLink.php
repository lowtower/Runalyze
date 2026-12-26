<?php

declare(strict_types=1);

namespace App\Component\Search;

final class SearchLink
{
    public const string WINDOW_URL = 'my/search';

    /**
     * @param string $sign possible signs: is (default), gt, ge, le, lt, ne, like
     */
    public static function urlFor(string $key, string|int|float|bool|null $value, string $sign = ''): string
    {
        $url = self::WINDOW_URL . '?get=true&' . urlencode($key) . '=' . urlencode((string) $value);

        return $sign === '' ? $url : $url . '&opt[' . urlencode($key) . ']=' . urlencode($sign);
    }
}

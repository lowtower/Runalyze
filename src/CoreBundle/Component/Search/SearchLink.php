<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Search;

final class SearchLink
{
    public const string WINDOW_URL = 'my/search';

    /**
     * @var array<string, scalar|null|array<array-key, scalar|null>>
     */
    private array $Params = [];

    /**
     * @var array<string, string>
     */
    private array $Signs = [];

    /**
     * The link label is already rendered HTML.
     */
    public function link(string $name): string
    {
        return '<a data-size="big" class="window" href="' . $this->url() . '">' . $name . '</a>';
    }

    public function url(): string
    {
        $parts = ['get=true'];

        foreach ($this->Params as $key => $value) {
            $encodedKey = str_replace(['%5B', '%5D'], ['[', ']'], urlencode($key));

            if (is_array($value)) {
                foreach ($value as $item) {
                    $parts[] = $encodedKey . '=' . urlencode((string) $item);
                }
            } else {
                $parts[] = $encodedKey . '=' . urlencode((string) $value);

                if (isset($this->Signs[$key])) {
                    $parts[] = 'opt[' . urlencode($key) . ']=' . urlencode($this->Signs[$key]);
                }
            }
        }

        return self::WINDOW_URL . '?' . implode('&', $parts);
    }

    public function fromTo(int $fromTimestamp, int $toTimestamp): void
    {
        $this->Params['date-from'] = date('d.m.Y', $fromTimestamp);
        $this->Params['date-to'] = date('d.m.Y', $toTimestamp);
    }

    /**
     * @param scalar|null|array<array-key, scalar|null> $value
     * @param string $sign possible signs: is (default), gt, ge, le, lt, ne, like
     */
    public function addParam(string $key, array|string|int|float|bool|null $value, string $sign = ''): void
    {
        $this->Params[$key] = $value;

        if ($sign !== '') {
            $this->Signs[$key] = $sign;
        }
    }

    public function sortBy(string $sort, bool $asc = false): void
    {
        $this->addParam('search-sort-by', $sort);
        $this->addParam('search-sort-order', $asc ? 'ASC' : 'DESC');
    }

    public function sendToMultiEditor(): void
    {
        $this->addParam('send-to-multi-editor', true);
    }

    /**
     * @param scalar|null|array<array-key, scalar|null> $value
     */
    public static function to(string $key, array|string|int|float|bool|null $value, string $text, string $sign = ''): string
    {
        $link = new self();
        $link->addParam($key, $value, $sign);

        return $link->link($text);
    }

    /**
     * @param scalar|null|array<array-key, scalar|null> $value
     */
    public static function urlFor(string $key, array|string|int|float|bool|null $value, string $sign = ''): string
    {
        $link = new self();
        $link->addParam($key, $value, $sign);

        return $link->url();
    }
}

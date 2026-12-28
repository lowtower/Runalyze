<?php

declare(strict_types=1);

namespace App\Twig;

use DateTimeInterface;
use IntlDateFormatter;
use IntlDatePatternGenerator;
use Symfony\Component\Translation\LocaleSwitcher;
use Twig\Attribute\AsTwigFilter;

final readonly class DateExtension
{
    public function __construct(
        private LocaleSwitcher $localeSwitcher
    ) {}

    /**
     * @param string $skeleton fields to show, the language decides on their order
     *
     * @see https://unicode-org.github.io/icu/userguide/format_parse/datetime/#date-field-symbol-table
     */
    #[AsTwigFilter(name: 'local_date')]
    public function localDate(DateTimeInterface $date, string $skeleton): string
    {
        $locale = $this->localeSwitcher->getLocale();

        return (string) new IntlDateFormatter(
            $locale,
            timezone: $date->getTimezone() ?: null,
            pattern: (string) new IntlDatePatternGenerator($locale)->getBestPattern($skeleton)
        )->format($date);
    }
}

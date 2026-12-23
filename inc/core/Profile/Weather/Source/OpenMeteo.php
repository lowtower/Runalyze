<?php

declare(strict_types=1);

namespace Runalyze\Profile\Weather\Source;

use Symfony\Contracts\Translation\TranslatorInterface;

class OpenMeteo extends AbstractSource
{
    public function getInternalProfileEnum(): int
    {
        return WeatherSourceProfile::OPEN_METEO;
    }

    public function getAttributionLabel(TranslatorInterface $translator): string
    {
        return 'open-meteo.com';
    }

    public function getAttributionUrl(): string
    {
        return 'https://open-meteo.com/';
    }
}

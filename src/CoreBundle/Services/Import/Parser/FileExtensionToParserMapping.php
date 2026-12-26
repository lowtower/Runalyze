<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services\Import\Parser;

final class FileExtensionToParserMapping
{
    /**
     * @var string[]
     */
    public const array MAPPING = [
        'csv' => Csv::class,
        'fitlog' => Fitlog::class,
        'fittemp' => Fit::class,
        'gpx' => Gpx::class,
        'hrm' => Hrm::class,
        'kml' => Kml::class,
        'logbook' => Logbook::class,
        'pwx' => Pwx::class,
        'slf' => Slf::class,
        'slf3' => Slf3::class,
        'slf4' => Slf4::class,
        'sml' => Sml::class,
        'tcx' => Tcx::class,
        'trk' => Trk::class,
        'xml' => Xml::class,
    ];

    public function getParserClassFor(string $extension): ?string
    {
        $extension = mb_strtolower($extension);

        if (array_key_exists($extension, self::MAPPING)) {
            return self::MAPPING[$extension];
        }

        return null;
    }
}

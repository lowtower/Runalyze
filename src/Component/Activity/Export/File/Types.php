<?php

declare(strict_types=1);

namespace App\Component\Activity\Export\File;

use App\Component\Activity\ActivityPresentationContext;
use InvalidArgumentException;
use Runalyze\Common\Enum\AbstractEnum;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Enum for export file types and their internal ids
 *
 * @author Hannes Christiansen
 *
 * @extends AbstractEnum<int>
 */
final class Types extends AbstractEnum
{
    public const int TCX = 1;

    public const int GPX = 2;

    public const int KML = 3;

    public const int FITLOG = 4;

    /**
     * Get exporter
     * @param int $typeid int from internal enum
     * @throws InvalidArgumentException
     */
    public static function get(int $typeid, ActivityPresentationContext $context, TranslatorInterface $translator): AbstractFileExporter
    {
        $classNames = self::classNamesArray();

        if (! isset($classNames[$typeid])) {
            throw new InvalidArgumentException('Invalid type id "' . $typeid . '".');
        }

        $className = $classNames[$typeid];

        return new $className($context, $translator);
    }

    /**
     * Get array with class names
     * @return array<int, class-string<AbstractFileExporter>>
     */
    private static function classNamesArray(): array
    {
        return [
            self::TCX => Tcx::class,
            self::GPX => Gpx::class,
            self::KML => Kml::class,
            self::FITLOG => Fitlog::class,
        ];
    }
}

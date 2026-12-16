<?php

/**
 * This file contains class::Types
 * @package Runalyze\Export\File
 */

namespace Runalyze\Export\File;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Common\Enum\AbstractEnum;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Enum for export file types and their internal ids
 *
 * @author Hannes Christiansen
 * @package Runalyze\Export\File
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
     * @throws \InvalidArgumentException
     */
    public static function get(int $typeid, ActivityPresentationContext $context, ?TranslatorInterface $translator = null): AbstractFileExporter
    {
        $classNames = self::classNamesArray();

        if (! isset($classNames[$typeid])) {
            throw new \InvalidArgumentException('Invalid type id "' . $typeid . '".');
        }

        $className = 'Runalyze\\Export\\File\\' . $classNames[$typeid];

        return new $className($context, $translator);
    }

    /**
     * Get array with class names
     * @return array<int, string>
     */
    private static function classNamesArray(): array
    {
        return [
            self::TCX => 'Tcx',
            self::GPX => 'Gpx',
            self::KML => 'Kml',
            self::FITLOG => 'Fitlog',
        ];
    }
}

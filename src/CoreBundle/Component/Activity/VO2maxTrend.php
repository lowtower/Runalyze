<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity;

use Runalyze\Bundle\CoreBundle\Component\Html\IconRenderer;

/**
 * Compares the VO2max of an activity with the current shape. The values are the classes of the arrow icon.
 */
enum VO2maxTrend: string
{
    case MuchHigher = 'fa-arrow-up';
    case Higher = 'fa-arrow-up fa-rotate-45';
    case Equal = 'fa-arrow-right';
    case Lower = 'fa-arrow-right fa-rotate-45';
    case MuchLower = 'fa-arrow-down';

    public static function compare(float $vo2max, float $currentShape): self
    {
        $difference = $vo2max - $currentShape;

        return match (true) {
            $difference > 3.0 => self::MuchHigher,
            $difference > 1.0 => self::Higher,
            $difference > -1.0 => self::Equal,
            $difference > -3.0 => self::Lower,
            default => self::MuchLower,
        };
    }

    public function icon(string $tooltip = '', bool $isTransparent = false): string
    {
        return IconRenderer::render('vo2max-icon small ' . $this->value . ($isTransparent ? ' unimportant' : ''), $tooltip);
    }
}

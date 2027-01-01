<?php

declare(strict_types=1);

namespace App\Component\Chart;

/**
 * Names of theme colors, see assets/styles/app.css. The browser replaces them by the values of the current theme.
 */
enum ChartColor: string
{
    case Blue = 'chart-1';
    case Orange = 'chart-2';
    case Aqua = 'chart-3';
    case Purple = 'chart-4';
    case Zone1 = 'zone-1';
    case Zone2 = 'zone-2';
    case Zone3 = 'zone-3';
    case Zone4 = 'zone-4';
    case Zone5 = 'zone-5';
    case Primary = 'primary';
    case Secondary = 'secondary';
    case Muted = 'muted';
    case Text = 'base-content';
    case Outline = 'outline';
    case Success = 'success';
    case Warning = 'warning';
    case Error = 'error';
}

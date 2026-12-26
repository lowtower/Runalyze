<?php

declare(strict_types=1);

namespace App\Component\Activity\Value;

enum EnergySource: string
{
    case Device = 'device';
    case Estimated = 'estimated';
    case Manual = 'manual';
}

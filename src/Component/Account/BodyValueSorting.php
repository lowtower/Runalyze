<?php

declare(strict_types=1);

namespace App\Component\Account;

enum BodyValueSorting: string
{
    case Date = 'time';
    case Weight = 'weight';
    case SleepDuration = 'sleepDuration';
    case RestingHeartRate = 'pulseRest';
    case MaximalHeartRate = 'pulseMax';
    case Fat = 'fat';
    case Water = 'water';
    case Muscles = 'muscles';
    case Notes = 'notes';
}

<?php

declare(strict_types=1);

namespace App\Component\Notifications;

enum MessageType: int
{
    case TemplateBased = 1;
    case PosterGenerated = 2;
    case BackupReady = 3;
    case Announcement = 4;
    case EquipmentLimitReached = 5;
}

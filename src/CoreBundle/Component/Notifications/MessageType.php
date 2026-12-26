<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Notifications;

enum MessageType: int
{
    case TemplateBased = 1;
    case PosterGenerated = 2;
    case BackupReady = 3;
    case Announcement = 4;
}

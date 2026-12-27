<?php

namespace App\Component\Notifications;

use App\Component\Notifications\Message\AnnouncementMessage;
use App\Component\Notifications\Message\BackupReadyMessage;
use App\Component\Notifications\Message\EquipmentLimitReachedMessage;
use App\Component\Notifications\Message\MessageInterface;
use App\Component\Notifications\Message\PosterGeneratedMessage;
use App\Component\Notifications\Message\TemplateBasedMessage;
use App\Entity\Notification;
use InvalidArgumentException;

class MessageFactory
{
    /**
     * @throws InvalidArgumentException if the type of the notification is unknown
     */
    public function getMessage(Notification $notification): MessageInterface
    {
        return match ($notification->getMessageType()) {
            MessageType::TemplateBased => new TemplateBasedMessage($notification->getData()),
            MessageType::PosterGenerated => new PosterGeneratedMessage($notification->getData()),
            MessageType::BackupReady => new BackupReadyMessage(),
            MessageType::Announcement => AnnouncementMessage::fromData($notification->getData()),
            MessageType::EquipmentLimitReached => new EquipmentLimitReachedMessage($notification->getData()),
        };
    }
}

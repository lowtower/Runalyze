<?php

namespace Runalyze\Bundle\CoreBundle\Component\Notifications;

use InvalidArgumentException;
use Runalyze\Bundle\CoreBundle\Component\Notifications\Message\AnnouncementMessage;
use Runalyze\Bundle\CoreBundle\Component\Notifications\Message\BackupReadyMessage;
use Runalyze\Bundle\CoreBundle\Component\Notifications\Message\MessageInterface;
use Runalyze\Bundle\CoreBundle\Component\Notifications\Message\PosterGeneratedMessage;
use Runalyze\Bundle\CoreBundle\Component\Notifications\Message\TemplateBasedMessage;
use Runalyze\Bundle\CoreBundle\Entity\Notification;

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
        };
    }
}

<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Notifications\Message;

use Runalyze\Bundle\CoreBundle\Component\Notifications\MessageType;
use Symfony\Component\Routing\RouterInterface;

class BackupReadyMessage implements MessageInterface
{
    public function getMessageType(): MessageType
    {
        return MessageType::BackupReady;
    }

    public function getData(): string
    {
        return '';
    }

    public function getLifetime(): int
    {
        return 5;
    }

    public function getText(\Symfony\Contracts\Translation\TranslatorInterface $translator): string
    {
        return $translator->trans('Your backup has been generated and is now available for download.');
    }

    public function hasLink(): bool
    {
        return true;
    }

    public function getLink(RouterInterface $router): string
    {
        return $router->generate('tools-backup');
    }

    public function isLinkInternal(): bool
    {
        return true;
    }

    public function getWindowSizeForInternalLink(): string
    {
        return '';
    }
}

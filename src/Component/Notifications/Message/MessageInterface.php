<?php

declare(strict_types=1);

namespace App\Component\Notifications\Message;

use App\Component\Notifications\MessageType;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

interface MessageInterface
{
    public function getMessageType(): MessageType;

    public function getData(): string;

    /**
     * @return null|int [days]
     */
    public function getLifetime(): ?int;

    public function getText(TranslatorInterface $translator): string;

    public function hasLink(): bool;

    public function getLink(RouterInterface $router): string;

    public function isLinkInternal(): bool;

    /**
     * @return string 'page' for native navigation, 'big' or 'small' for overlays, otherwise default overlay size
     */
    public function getWindowSizeForInternalLink(): string;
}

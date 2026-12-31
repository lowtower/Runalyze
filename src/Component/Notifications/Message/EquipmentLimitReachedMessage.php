<?php

declare(strict_types=1);

namespace App\Component\Notifications\Message;

use App\Component\Notifications\MessageType;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class EquipmentLimitReachedMessage implements MessageInterface
{
    public function __construct(
        private string $equipmentName
    ) {}

    public function getMessageType(): MessageType
    {
        return MessageType::EquipmentLimitReached;
    }

    public function getData(): string
    {
        return $this->equipmentName;
    }

    public function getLifetime(): int
    {
        return 30;
    }

    public function getText(TranslatorInterface $translator): string
    {
        return $translator->trans('Your equipment "%name%" has reached its maximal distance or duration.', [
            '%name%' => $this->equipmentName,
        ]);
    }

    public function hasLink(): bool
    {
        return true;
    }

    public function getLink(RouterInterface $router): string
    {
        return $router->generate('equipment-overview');
    }

    public function isLinkInternal(): bool
    {
        return true;
    }

    public function getWindowSizeForInternalLink(): string
    {
        return 'page';
    }
}

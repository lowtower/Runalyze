<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Notifications\Message;

use Runalyze\Bundle\CoreBundle\Component\Notifications\MessageType;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * A text that an administrator sends to the accounts, with an optional link to another website.
 */
final readonly class AnnouncementMessage implements MessageInterface
{
    /**
     * Size of the column in bytes.
     */
    private const int MAX_DATA_LENGTH = 255;

    /**
     * @param null|int $lifetime [days] (only required to create notifications)
     */
    public function __construct(
        private string $text,
        private string $link = '',
        private ?int $lifetime = null
    ) {}

    public static function fromData(string $data): self
    {
        $content = json_decode($data, true);
        $text = is_array($content) ? ($content['text'] ?? '') : '';
        $link = is_array($content) ? ($content['link'] ?? '') : '';

        return new self(is_string($text) ? $text : '', is_string($link) ? $link : '');
    }

    public function getMessageType(): MessageType
    {
        return MessageType::Announcement;
    }

    /**
     * @throws \JsonException if the text or the link is not valid UTF-8
     */
    public function getData(): string
    {
        $data = json_encode(
            array_filter([
                'text' => $this->text,
                'link' => $this->link,
            ], static fn (string $value): bool => $value !== ''),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );

        // The column only stores characters of up to three bytes, so others such as emojis stay escaped.
        return (string) preg_replace_callback(
            '~[\x{10000}-\x{10FFFF}]~u',
            static fn (array $match): string => trim(json_encode($match[0], JSON_THROW_ON_ERROR), '"'),
            $data
        );
    }

    /**
     * @throws \JsonException if the text or the link is not valid UTF-8
     */
    public function isStorable(): bool
    {
        return strlen($this->getData()) <= self::MAX_DATA_LENGTH;
    }

    public function getLifetime(): ?int
    {
        return $this->lifetime;
    }

    public function getText(?TranslatorInterface $translator = null): string
    {
        return $this->text;
    }

    public function hasLink(): bool
    {
        return $this->link !== '';
    }

    public function getLink(?RouterInterface $router = null): string
    {
        return $this->link;
    }

    public function isLinkInternal(): bool
    {
        return false;
    }

    public function getWindowSizeForInternalLink(): string
    {
        return '';
    }
}

<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Export\Share;

use InvalidArgumentException;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Common\Enum\AbstractEnum;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Enum for share types and their internal ids
 *
 * @author Hannes Christiansen
 *
 * @extends AbstractEnum<int>
 */
final class Types extends AbstractEnum
{
    public const int TWITTER = 1;

    public const int FACEBOOK = 2;

    public const int GOOGLE_PLUS = 3;

    public const int HTML = 4;

    public const int IFRAME = 5;

    /**
     * Get sharer
     * @param int $typeid int from internal enum
     * @throws InvalidArgumentException
     */
    public static function get(int $typeid, ActivityPresentationContext $context, TranslatorInterface $translator, ?string $publicActivityUrl = null, ?string $shareImageUrl = null): AbstractSharer
    {
        $classNames = self::classNamesArray();

        if (! isset($classNames[$typeid])) {
            throw new InvalidArgumentException('Invalid type id "' . $typeid . '".');
        }

        $className = $classNames[$typeid];

        return new $className($context, $translator, $publicActivityUrl, $shareImageUrl);
    }

    /**
     * Get array with class names
     * @return array<int, class-string<AbstractSharer>>
     */
    private static function classNamesArray(): array
    {
        return [
            self::TWITTER => Twitter::class,
            self::FACEBOOK => Facebook::class,
            self::GOOGLE_PLUS => GooglePlus::class,
            self::HTML => Html::class,
            self::IFRAME => IFrame::class,
        ];
    }
}

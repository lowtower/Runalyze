<?php

declare(strict_types=1);

namespace App\Component\Configuration\Parameter;

use Symfony\Contracts\Translation\TranslatorInterface;

class ColorTheme extends Select
{
    /**
     * The browser chooses the theme, following the setting of the device.
     */
    public const string SYSTEM = 'system';

    public const string LIGHT = 'light';

    public const string DARK = 'dark';

    public function __construct(TranslatorInterface $translator)
    {
        parent::__construct(self::SYSTEM, [
            self::SYSTEM => $translator->trans('Same as the device'),
            self::LIGHT => $translator->trans('Light theme'),
            self::DARK => $translator->trans('Dark theme'),
        ]);
    }

    /**
     * @return string|null name of the theme in assets/styles/app.css, null if the browser chooses it
     */
    public function themeName(): ?string
    {
        return match ($this->value()) {
            self::LIGHT => 'runalyze',
            self::DARK => 'runalyze-dark',
            default => null,
        };
    }
}

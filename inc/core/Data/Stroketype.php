<?php

declare(strict_types=1);

namespace Runalyze\Data;

use Runalyze\Profile\FitSdk\StrokeTypeProfile;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

class Stroketype
{
    protected int $Identifier;

    private readonly TranslatorInterface $translator;

    public function __construct(
        int $identifier,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        $this->set($identifier);
    }

    /**
     * @throws \InvalidArgumentException
     */
    public function set(int $identifier): void
    {
        if (! in_array($identifier, self::completeList(), true)) {
            throw new \InvalidArgumentException('Invalid stroke type identifier: ' . $identifier);
        }

        $this->Identifier = $identifier;
    }

    public static function completeList(): array
    {
        return StrokeTypeProfile::getEnum();
    }

    public function id(): int
    {
        return $this->Identifier;
    }

    public function string(): string
    {
        return match ($this->Identifier) {
            StrokeTypeProfile::FREESTYLE => $this->translator->trans('Freestyle'),
            StrokeTypeProfile::BACK => $this->translator->trans('Backstroke'),
            StrokeTypeProfile::BREAST => $this->translator->trans('Breaststroke'),
            StrokeTypeProfile::BUTTERFLY => $this->translator->trans('Butterfly'),
            StrokeTypeProfile::DRILL => $this->translator->trans('Drill'),
            StrokeTypeProfile::MIXED => $this->translator->trans('Mixed'),
            StrokeTypeProfile::BREAK => $this->translator->trans('Break'),
            default => '',
        };
    }

    public function shortString(): string
    {
        return match ($this->Identifier) {
            StrokeTypeProfile::FREESTYLE => $this->translator->trans('Freestyle'),
            StrokeTypeProfile::BACK => $this->translator->trans('Back'),
            StrokeTypeProfile::BREAST => $this->translator->trans('Breast'),
            StrokeTypeProfile::BUTTERFLY => $this->translator->trans('Butterfly'),
            StrokeTypeProfile::DRILL => $this->translator->trans('Drill'),
            StrokeTypeProfile::MIXED => $this->translator->trans('Mixed'),
            StrokeTypeProfile::BREAK => $this->translator->trans('Break'),
            default => '',
        };
    }

    public function isBreak(): bool
    {
        return $this->Identifier === StrokeTypeProfile::BREAK;
    }
}

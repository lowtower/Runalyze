<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Weather;

use Runalyze\Bundle\CoreBundle\Component\Html\TooltipRenderer;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class WindIcon
{
    public function __construct(
        private WindSpeed $speed,
        private WindDegree $degree,
        private TranslatorInterface $translator
    ) {}

    public function code(): string
    {
        if ($this->speed->isUnknown() && $this->degree->isUnknown()) {
            return '';
        }

        $beaufortScale = new BeaufortScale($this->translator, $this->speed);
        $descriptions = [];
        $direction = '';

        if (! $this->speed->isUnknown()) {
            $descriptions[] = $this->speed->string();
            $descriptions[] = $beaufortScale->shortString();
        }

        if (! $this->degree->isUnknown()) {
            $descriptions[] = $this->degree->string();
            $direction = '<span class="windicon-direction" style="transform:rotate(' . $this->degree->value() . 'deg);"></span> ';
        }

        $tooltip = $this->translator->trans('Wind') . ': ' . implode(', ', $descriptions);

        return '<span class="windicon" ' . TooltipRenderer::attributes($tooltip, doubleEncode: false) . '>'
            . $direction
            . ($this->speed->isUnknown() ? '?' : $beaufortScale->string(false))
            . '</span>';
    }
}

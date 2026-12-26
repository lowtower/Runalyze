<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset\Column;

use Runalyze\Bundle\CoreBundle\Component\Dataset\AbstractDatasetColumn;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Bundle\CoreBundle\Component\Html\ActionIcon;

final class Setting extends AbstractDatasetColumn
{
    public function fields(): array
    {
        return ['is_public'];
    }

    public function label(): string
    {
        return $this->translator->trans('Setting');
    }

    public function shortLabel(): string
    {
        return '';
    }

    public function hasPrivacyOption(): bool
    {
        return false;
    }

    public function stringFor(DatasetContext $context): string
    {
        if (! $context->isShared() && $context->activity()->id() > 0) {
            return $this->getCodeForDropdown($this->inlineDropdownWithRealLinks($context));
        }

        return '';
    }

    public function stringForExample(DatasetContext $context): string
    {
        return $this->getCodeForDropdown($this->inlineDropdownWithFakeLinks($context));
    }

    private function getCodeForDropdown(string $menu): string
    {
        return '<div class="inline-menu"><ul><li class="with-submenu">'
            . '<span class="link"><i class="fa fa-fw fa-wrench"></i></span>'
            . '<ul class="submenu">' . $menu . '</ul>'
            . '</li></ul></div>';
    }

    private function inlineDropdownWithRealLinks(DatasetContext $context): string
    {
        $id = $context->activity()
            ->id();

        $html = '<li><a data-size="small" class="window" href="' . $context->linker()->editUrl() . '">' . ActionIcon::EDIT . ' ' . $this->translator->trans('Edit') . '</a> </li>';
        $html .= '<li><span class="link" data-action="privacy" data-activityid="' . $id . '">' . $this->privacyIconAndLabel($context) . '</span></li>';
        $html .= '<li><span class="link" data-action="delete" data-activityid="' . $id . '" data-confirm="' . $this->translator->trans('Do you really want to delete this activity?') . '"><i class="fa fa-fw fa-trash"></i> ' . $this->translator->trans('Delete activity') . '</span></li>';
        $publicUrl = $context->publicActivityUrl();
        if ($publicUrl !== null) {
            $html .= '<li><a href="' . htmlspecialchars($publicUrl) . '" target="_blank" data-runalyze-stop-propagation>' . ActionIcon::LINK . ' ' . $this->translator->trans('Public link') . '</a></li>';
        }

        // #TSC also include the tools
        $html .= '<li class="separator"></li>';

        return $html . Tools::inlineDropdownWithRealLinks($this->translator, $context);
    }

    private function inlineDropdownWithFakeLinks(DatasetContext $context): string
    {
        $html = '<li><span class="link">' . ActionIcon::EDIT . ' ' . $this->translator->trans('Edit') . '</span></li>';
        $html .= '<li><span class="link">' . $this->privacyIconAndLabel($context) . '</span></li>';
        $html .= '<li><span class="link"><i class="fa fa-fw fa-trash"></i> ' . $this->translator->trans('Delete activity') . '</span></li>';
        $html .= ($context->activity()->isPublic())
            ? '<li><span class="link">' . ActionIcon::LINK . ' ' . $this->translator->trans('Public link') . '</span></li>'
            : '';

        // #TSC also include the tools
        $html .= Tools::inlineDropdownWithFakeLinks($this->translator, $context);

        return $html;
    }

    private function privacyIconAndLabel(DatasetContext $context): string
    {
        if ($context->activity()->isPublic()) {
            $privacyLabel = $this->translator->trans('Make private');
            $privacyIcon = 'fa-lock';
        } else {
            $privacyLabel = $this->translator->trans('Make public');
            $privacyIcon = 'fa-unlock';
        }

        return '<i class="fa fa-fw ' . $privacyIcon . '"></i> ' . $privacyLabel;
    }

    public function cssClass(): string
    {
        return 'small l';
    }
}

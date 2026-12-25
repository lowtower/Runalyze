<?php

declare(strict_types=1);

/**
 * This file contains class::Route
 * @package Runalyze
 */

namespace Runalyze\Dataset\Keys;

use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Bundle\CoreBundle\Component\Html\ActionIcon;

/**
 * Dataset key: Setting
 *
 * @author Hannes Christiansen
 * @author Michael Pohl
 * @package Runalyze\Dataset\Keys
 */
class Setting extends AbstractKey
{
    /**
     * if true, this Settings also include the links from Tools.
     */
    public const bool INCLUDE_TOOLS = true;

    /**
     * Enum id
     */
    public function id(): int
    {
        return \Runalyze\Dataset\Keys::SETTING;
    }

    /**
     * Database key
     */
    public function column(): string
    {
        return 'is_public';
    }

    public function isInDatabase(): bool
    {
        return true;
    }

    /**
     * @codeCoverageIgnore
     */
    public function label(): string
    {
        return $this->translator->trans('Setting');
    }

    /**
     * @codeCoverageIgnore
     */
    public function shortLabel(): string
    {
        return '';
    }

    /**
     * @codeCoverageIgnore
     */
    public function hasPrivacyOption(): bool
    {
        return false;
    }

    /**
     * Get string to display this dataset value
     */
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

    /**
     * @param string $menu
     */
    protected function getCodeForDropdown($menu): string
    {
        return '<div class="inline-menu"><ul><li class="with-submenu">'
            . '<span class="link"><i class="fa fa-fw fa-wrench"></i></span>'
            . '<ul class="submenu">' . $menu . '</ul>'
            . '</li></ul></div>';
    }

    /**
     * @codeCoverageIgnore
     */
    protected function inlineDropdownWithRealLinks(DatasetContext $context): string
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

    /**
     * @codeCoverageIgnore
     */
    protected function inlineDropdownWithFakeLinks(DatasetContext $context): string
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

    protected function privacyIconAndLabel(DatasetContext $context): string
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

    /**
     * @codeCoverageIgnore
     */
    public function cssClass(): string
    {
        return 'small l';
    }
}

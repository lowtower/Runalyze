<?php

/**
 * This file contains class::Linker
 * @package Runalyze\View\Activity
 */

namespace Runalyze\View\Activity;

use Icon;
use Runalyze\Activity\Duration;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityLinkRenderer;
use Runalyze\Bundle\CoreBundle\Component\Activity\DataBrowserLinker;
use Runalyze\Bundle\CoreBundle\Component\Html\TooltipRenderer;
use Runalyze\Model\Activity;
use Runalyze\Model\Sport;
use Runalyze\Translation\TranslatorRegistry;
use Runalyze\Util\LocalTime;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Linker for activities
 *
 * @author Hannes Christiansen
 * @package Runalyze\View\Activity
 */
class Linker
{
    private readonly TranslatorInterface $translator;

    public function __construct(
        protected Activity\Entity $Activity,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
    }

    public function editUrl(): string
    {
        return 'activity/' . $this->Activity->id() . '/edit';
    }

    /**
     * @param string $name displayed link name
     * @return string HTML-link to this training
     */
    public function link(string $name): string
    {
        return ActivityLinkRenderer::link($this->Activity->id(), $name);
    }

    /**
     * @param string $tooltipCssClass optional, e.g. 'atRight'
     * @return string HTML-link to this training
     */
    public function linkWithSportIcon(Sport\Entity $sport, string $tooltipCssClass = ''): string
    {
        return $this->link($this->codeWithSportIcon($sport, $tooltipCssClass));
    }

    /**
     * @param string $tooltipCssClass optional, e.g. 'atRight'
     * @return string HTML-code that can be linked to this training
     */
    public function codeWithSportIcon(Sport\Entity $sport, string $tooltipCssClass = ''): string
    {
        $Time = new Duration($this->Activity->duration());
        $code = $sport->icon()
            ->code();

        return TooltipRenderer::wrap(
            $code,
            $sport->name() . (! $Time->isZero() ? ': ' . $Time->string() : ''),
            $tooltipCssClass,
            doubleEncode: false,
            renderEmpty: true
        );
    }

    public function weekLink(string $name = ''): string
    {
        if ($name === '') {
            $name = new LocalTime($this->Activity->timestamp(), $this->translator)->format('d.m.Y');
        }

        return new DataBrowserLinker($this->translator)->weekLink($name, $this->Activity->timestamp());
    }

    public function urlToElevationCorrection(): string
    {
        return 'activity/' . $this->Activity->id() . '/elevation-correction';
    }

    public function urlToElevationInfo(string $data = ''): string
    {
        return 'activity/' . $this->Activity->id() . '/elevation-info' . ($data !== '' ? '?' . $data : '');
    }

    public function urlToClimbScore(): string
    {
        return 'activity/' . $this->Activity->id() . '/climb-score';
    }

    public function urlToVO2maxinfo(string $data = ''): string
    {
        return 'activity/' . $this->Activity->id() . '/vo2max-info' . ($data !== '' ? '?' . $data : '');
    }

    public function urlToRoundsInfo(string $data = ''): string
    {
        return 'activity/' . $this->Activity->id() . '/splits-info' . ($data !== '' ? '?' . $data : '');
    }

    /**
     * @param int $id id of training
     * @param string $text by default: Icon::$EDIT
     */
    public static function editLink(int $id, string $text = '', string $linkId = '', string $linkClass = ''): string
    {
        if ($text === '') {
            $text = Icon::$EDIT;
        }

        $idAttribute = $linkId === '' ? '' : ' id="' . htmlspecialchars($linkId, ENT_QUOTES) . '"';
        $classAttribute = $linkClass === '' ? 'window' : 'window ' . htmlspecialchars($linkClass, ENT_QUOTES);

        return '<a data-size="small" class="' . $classAttribute . '"' . $idAttribute
            . ' href="activity/' . $id . '/edit">' . $text . '</a>';
    }

    public function smallEditLink(): string
    {
        return self::editLink($this->Activity->id());
    }
}

<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity;

use LogicException;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\ActivityDetails;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\Duration;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\WeekStart;
use Runalyze\Bundle\CoreBundle\Component\Date\LocalTime;
use Runalyze\Bundle\CoreBundle\Component\Html\ActionIcon;
use Runalyze\Bundle\CoreBundle\Component\Html\TooltipRenderer;
use Runalyze\Bundle\CoreBundle\Component\Sport\SportDetails;

/**
 * Linker for activities
 *
 * @author Hannes Christiansen
 */
class ActivityLinker
{
    private readonly DataBrowserLinker $navigationLinker;

    public function __construct(
        protected ActivityDetails $Activity,
        ?WeekStart $weekStart = null
    ) {
        $this->navigationLinker = new DataBrowserLinker(weekStart: $weekStart);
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
        return ActivityLinkRenderer::link($this->activityId(), $name);
    }

    /**
     * @param string $tooltipCssClass optional, e.g. 'atRight'
     * @return string HTML-link to this training
     */
    public function linkWithSportIcon(SportDetails $sport, string $tooltipCssClass = ''): string
    {
        return $this->link($this->codeWithSportIcon($sport, $tooltipCssClass));
    }

    /**
     * @param string $tooltipCssClass optional, e.g. 'atRight'
     * @return string HTML-code that can be linked to this training
     */
    public function codeWithSportIcon(SportDetails $sport, string $tooltipCssClass = ''): string
    {
        $Time = new Duration($this->Activity->duration());

        return TooltipRenderer::wrap(
            $sport->icon(),
            $sport->name . (! $Time->isZero() ? ': ' . $Time->string() : ''),
            $tooltipCssClass,
            doubleEncode: false,
            renderEmpty: true
        );
    }

    public function weekLink(string $name = ''): string
    {
        if ($name === '') {
            $name = new LocalTime($this->Activity->timestamp())->format('d.m.Y');
        }

        return $this->navigationLinker->weekLink($name, $this->Activity->timestamp());
    }

    public function urlToElevationCorrection(): string
    {
        return 'activity/' . $this->Activity->id() . '/elevation-correction';
    }

    public function urlToElevationInfo(): string
    {
        return 'activity/' . $this->Activity->id() . '/elevation-info';
    }

    public function urlToUseCalculatedElevation(): string
    {
        return 'activity/' . $this->Activity->id() . '/use-calculated-elevation';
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
     * @param string $text by default: ActionIcon::EDIT
     */
    public static function editLink(int $id, string $text = '', string $linkId = '', string $linkClass = ''): string
    {
        if ($text === '') {
            $text = ActionIcon::EDIT;
        }

        $idAttribute = $linkId === '' ? '' : ' id="' . htmlspecialchars($linkId, ENT_QUOTES) . '"';
        $classAttribute = $linkClass === '' ? 'window' : 'window ' . htmlspecialchars($linkClass, ENT_QUOTES);

        return '<a data-size="small" class="' . $classAttribute . '"' . $idAttribute
            . ' href="activity/' . $id . '/edit">' . $text . '</a>';
    }

    public function smallEditLink(): string
    {
        return self::editLink($this->activityId());
    }

    /**
     * @throws LogicException if the activity has not been saved yet
     */
    private function activityId(): int
    {
        return $this->Activity->id() ?? throw new LogicException('An activity without an id cannot be linked.');
    }
}

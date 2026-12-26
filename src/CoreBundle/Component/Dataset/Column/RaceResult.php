<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset\Column;

use Runalyze\Bundle\CoreBundle\Component\Activity\RaceResultDataview;
use Runalyze\Bundle\CoreBundle\Component\Activity\RaceResultDetails;
use Runalyze\Bundle\CoreBundle\Component\Dataset\AbstractDatasetColumn;
use Runalyze\Bundle\CoreBundle\Component\Dataset\CellTemplate;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Bundle\CoreBundle\Component\Html\IconRenderer;

final class RaceResult extends AbstractDatasetColumn
{
    public function label(): string
    {
        return $this->translator->trans('Race result');
    }

    public function shortLabel(): string
    {
        return '';
    }

    public function joinDefinition(string $tablePrefix): array
    {
        return [
            'alias' => 'raceresult_placements',
            'join' => 'LEFT JOIN `' . $tablePrefix . 'raceresult` AS `rrd` ON `rrd`.`activity_id` = `t`.id',
            'field' => '`rrd`.`name` as `race_name`, `rrd`.`official_time`, `rrd`.`official_distance`, `rrd`.`place_total`, `rrd`.`place_gender`, `rrd`.`place_ageclass`, `rrd`.`participants_total`, `rrd`.`participants_ageclass`, `rrd`.`participants_gender`',
        ];
    }

    public function description(): string
    {
        return $this->translator->trans('Your placements at races');
    }

    public function contentFor(DatasetContext $context): string|CellTemplate
    {
        if ($context->activity()->id() <= 0 || ! $context->hasData('official_distance')) {
            return '';
        }

        $icon = $this->icon($context, new RaceResultDetails(
            (string) $context->data('race_name'),
            (float) $context->data('official_distance'),
            (float) $context->data('official_time'),
            $this->nullableInt($context, 'place_total'),
            $this->nullableInt($context, 'place_gender'),
            $this->nullableInt($context, 'place_ageclass'),
            $this->nullableInt($context, 'participants_total'),
            $this->nullableInt($context, 'participants_gender'),
            $this->nullableInt($context, 'participants_ageclass')
        ));

        return $context->isShared() ? $icon : CellTemplate::windowLink('my/raceresult/' . $context->activity()->id(), $icon);
    }

    public function exampleFor(DatasetContext $context): string
    {
        return $this->icon($context, new RaceResultDetails($this->translator->trans('Race name'), 10.0, 2400.0, 4, 5, 2, 2000, 300, 100));
    }

    private function nullableInt(DatasetContext $context, string $key): ?int
    {
        $value = $context->data($key, true);

        return $value === null ? null : (int) $value;
    }

    private function icon(DatasetContext $context, RaceResultDetails $raceResult): string
    {
        $view = new RaceResultDataview($raceResult, $this->translator);
        $lines = $raceResult->name === '' ? [] : [$raceResult->name];
        $lines[] = $this->translator->trans('Official distance') . ': ' . $context->dataview()->formatDistance($raceResult->officialDistance);
        $lines[] = $this->translator->trans('Official time') . ': ' . $view->officialTime()->competitionString();
        if ($raceResult->placeTotal !== null) {
            $lines[] = $this->translator->trans('Total') . ': ' . $view->placementTotalWithParticipants();
        }

        if ($raceResult->placeAgeclass !== null) {
            $lines[] = $this->translator->trans('Age group') . ': ' . $view->placementAgeClassWithParticipants();
        }

        if ($raceResult->placeGender !== null) {
            $lines[] = $this->translator->trans('Gender') . ': ' . $view->placementGenderWithParticipants();
        }

        return IconRenderer::render('fa-trophy', implode('<br>', $lines) . '<br>');
    }
}

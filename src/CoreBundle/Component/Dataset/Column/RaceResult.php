<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset\Column;

use Runalyze\Bundle\CoreBundle\Component\Activity\RaceResultDataview;
use Runalyze\Bundle\CoreBundle\Component\Dataset\AbstractDatasetColumn;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Bundle\CoreBundle\Component\Html\IconRenderer;
use Runalyze\Model\RaceResult\Entity as RaceResultEntity;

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

    public function stringFor(DatasetContext $context): string
    {
        if ($context->activity()->id() <= 0 || ! $context->hasData('official_distance')) {
            return '';
        }

        $icon = $this->icon($context, new RaceResultEntity([
            RaceResultEntity::NAME => $context->data('race_name'),
            RaceResultEntity::OFFICIAL_TIME => $context->data('official_time'),
            RaceResultEntity::OFFICIAL_DISTANCE => $context->data('official_distance'),
            RaceResultEntity::PLACE_TOTAL => $context->data('place_total', true),
            RaceResultEntity::PLACE_GENDER => $context->data('place_gender', true),
            RaceResultEntity::PLACE_AGECLASS => $context->data('place_ageclass', true),
            RaceResultEntity::PARTICIPANTS_TOTAL => $context->data('participants_total', true),
            RaceResultEntity::PARTICIPANTS_GENDER => $context->data('participants_gender', true),
            RaceResultEntity::PARTICIPANTS_AGECLASS => $context->data('participants_ageclass', true),
        ]));

        return $context->isShared() ? $icon : '<a class="window" href="my/raceresult/' . $context->activity()->id() . '">' . $icon . '</a>';
    }

    public function stringForExample(DatasetContext $context): string
    {
        return $this->icon($context, new RaceResultEntity([
            RaceResultEntity::NAME => $this->translator->trans('Race name'),
            RaceResultEntity::OFFICIAL_TIME => 2400,
            RaceResultEntity::OFFICIAL_DISTANCE => 10.00,
            RaceResultEntity::PLACE_TOTAL => 4,
            RaceResultEntity::PLACE_GENDER => 5,
            RaceResultEntity::PLACE_AGECLASS => 2,
            RaceResultEntity::PARTICIPANTS_TOTAL => 2000,
            RaceResultEntity::PARTICIPANTS_GENDER => 300,
            RaceResultEntity::PARTICIPANTS_AGECLASS => 100,
        ]));
    }

    private function icon(DatasetContext $context, RaceResultEntity $raceResult): string
    {
        $view = new RaceResultDataview($raceResult, $this->translator);
        $lines = $raceResult->name() === '' ? [] : [$raceResult->name()];
        $lines[] = $this->translator->trans('Official distance') . ': ' . $context->dataview()->formatDistance($raceResult->officialDistance());
        $lines[] = $this->translator->trans('Official time') . ': ' . $view->officialTime()->competitionString();
        if ($raceResult->placeTotal() !== null) {
            $lines[] = $this->translator->trans('Total') . ': ' . $view->placementTotalWithParticipants();
        }

        if ($raceResult->placeAgeclass() !== null) {
            $lines[] = $this->translator->trans('Age group') . ': ' . $view->placementAgeClassWithParticipants();
        }

        if ($raceResult->placeGender() !== null) {
            $lines[] = $this->translator->trans('Gender') . ': ' . $view->placementGenderWithParticipants();
        }

        return IconRenderer::render('fa-trophy', implode('<br>', $lines) . '<br>');
    }
}

<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Export\Share;

/**
 * Exporter for: Html
 *
 * @author Hannes Christiansen
 * @author Michael Pohl
 */
class Html extends AbstractSnippetSharer
{
    public function enum(): int
    {
        return Types::HTML;
    }

    public function isPossible(): bool
    {
        return true;
    }

    public function name(): string
    {
        return $this->translator->trans('HTML');
    }

    /**
     * @return array{title: string, date: string, duration: string, pace: string, heart_rate: string, elevation: string, url: string|null}
     */
    public function templateData(string $activityUrl, bool $isLocalhost): array
    {
        $activity = $this->Context->activity();
        $dataview = $this->Context->dataview();
        $hasDistance = $activity->distance() > 0;

        return [
            'title' => ($hasDistance ? $dataview->distance() . ' ' : '') . $this->Context->titleByTypeOrSport(),
            'date' => $dataview->date(),
            'duration' => $dataview->duration()->string(),
            'pace' => $hasDistance ? $this->formattedPace() : '',
            'heart_rate' => $activity->hrAvg() > 0 ? $dataview->hrAvg()->string() : '',
            'elevation' => $activity->elevation() > 0 ? $dataview->elevation()->string() : '',
            'url' => $isLocalhost || ! $activity->isPublic() ? null : $activityUrl,
        ];
    }
}

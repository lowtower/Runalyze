<?php

declare(strict_types=1);

namespace App\Component\Activity\TrainingView;

use App\Component\Activity\ActivityPresentationContext;
use App\Component\Activity\TrainingView\Box\BoxedValue;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Markup;

/**
 * Most important values of an activity, the first one is the headline.
 */
final readonly class Overview
{
    public function __construct(
        private ActivityPresentationContext $context,
        private TranslatorInterface $translator
    ) {}

    /**
     * Data for the twig template `activity/training_view/overview.html.twig`
     *
     * @return list<array<string, mixed>>
     */
    public function templateData(): array
    {
        return array_values(array_map(
            static fn (BoxedValue $value): array => $value->templateData(),
            array_filter($this->values(), static fn (BoxedValue $value): bool => ! $value->isEmpty())
        ));
    }

    /**
     * @return list<BoxedValue>
     */
    private function values(): array
    {
        $activity = $this->context->activity();
        $dataview = $this->context->dataview();
        $hasDistance = $activity->distance() > 0;
        $hasPauses = ($activity->elapsedTime() ?? 0) > $activity->duration();
        $heartRate = $this->translator->trans('Heart rate');

        return [
            ...($hasDistance ? [new Box\Distance($this->context, $this->translator)] : []),
            new BoxedValue($dataview->duration()->string(), '', $this->translator->trans('Time')),
            ...($hasDistance ? [new Box\Pace($this->context, $this->translator)] : []),
            new BoxedValue(BoxedValue::valueOrDash($activity->hrAvg()), 'bpm', $this->translator->trans('avg.') . ' ' . $heartRate),
            new BoxedValue(BoxedValue::valueOrDash($activity->hrMax()), 'bpm', $this->translator->trans('max.') . ' ' . $heartRate),
            new Box\Elevation($this->context),
            new Box\Energy($this->context, $this->translator),
            new BoxedValue(BoxedValue::valueOrDash($dataview->vo2max()), '', new Markup('VO<sub>2</sub>max', 'UTF-8'), $dataview->effectiveVO2maxIcon(), 'vo2max'),
            new Box\Trimp($this->context, $this->translator),
            ...($hasPauses ? [new BoxedValue($dataview->elapsedTime(), '', $this->translator->trans('Elapsed time'))] : []),
        ];
    }
}

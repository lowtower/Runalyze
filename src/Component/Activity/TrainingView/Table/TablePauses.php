<?php

declare(strict_types=1);

namespace App\Component\Activity\TrainingView\Table;

use App\Component\Activity\ActivityPresentationContext;
use App\Component\Activity\Value\Duration;
use App\Component\Activity\Value\HeartRate;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Display pauses
 *
 * @author codeproducer
 */
class TablePauses
{
    public function __construct(
        protected ActivityPresentationContext $context,
        private readonly TranslatorInterface $translator
    ) {}

    /**
     * Data for the twig template `activity/training_view/table.html.twig`
     *
     * @return array<string, mixed>
     */
    public function templateData(): array
    {
        $pauses = $this->context->trackdata()->pauses();
        $fullTime = $this->context->activity()->elapsedTime() ?? 0;

        $settings = $this->context->viewSettings();
        $unit = $settings->heartRateUnit();
        $hr = new HeartRate(0, $settings->athlete(), $unit);
        $allPause = 0;
        $rows = [];

        $len = $pauses->count();

        for ($i = 0; $i < $len; ++$i) {
            $pause = $pauses[$i];

            $cells = [
                $this->cell(($i + 1) . '.'),
                $this->cell(Duration::format($pause->getTimeIndex())),
                $this->cell(Duration::format($pause->getDuration())),
            ];

            if ($pause->hasHeartRateDetails()) {
                $hr->setBPM($pause->getHeartRateAtStart());
                $cells[] = $this->cell($hr->inBPM() > 0 ? $hr->string() : '-');

                $start = $hr->inPercent();
                $hr->setBPM($pause->getHeartRateAtEnd());
                $end = $hr->inPercent();
                $difference = -$pause->getHeartRateDifference();

                if ($difference === 0) {
                    $differenceText = '-';
                } elseif (! $unit->isBPM() && $start !== null && $end !== null) {
                    $differenceText = ($end - $start) . "\u{A0}%";
                } else {
                    $differenceText = $difference . "\u{A0}bpm";
                }

                $cells[] = $this->cell($differenceText);
                $cells[] = $this->cell($hr->inBPM() > 0 ? $hr->string() : '-');
            } else {
                $cells[] = [
                    'content' => '',
                    'colspan' => 3,
                    'italic' => false,
                ];
            }

            $allPause += $pause->getDuration();

            $rows[] = [
                'cells' => $cells,
            ];
        }

        return [
            'header' => $this->headerTemplateData(),
            'bodies' => [
                [
                    'rows' => $rows,
                ],
                [
                    'rows' => $this->summaryRowsTemplateData($allPause, $fullTime),
                ],
            ],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function headerTemplateData(): array
    {
        return [
            $this->cell('#'),
            $this->cell($this->translator->trans('Time')),
            $this->cell($this->translator->trans('Duration')),
            $this->cell($this->translator->trans('Heart rate') . ' (' . $this->translator->trans('Start') . ')'),
            $this->cell($this->translator->trans('Difference')),
            $this->cell($this->translator->trans('Heart rate') . ' (' . $this->translator->trans('End') . ')'),
        ];
    }

    /**
     * Summary rows: total pause time and its share of the total time
     *
     * @param float $allPause [s]
     * @param float $fullTime [s]
     * @return array<int, array<string, mixed>>
     */
    private function summaryRowsTemplateData(float $allPause, float $fullTime): array
    {
        $rows = [
            [
                'is_separated' => true,
                'cells' => [
                    [
                        'content' => '',
                        'colspan' => 2,
                        'italic' => false,
                    ],
                    [
                        'content' => Duration::format($allPause),
                        'colspan' => 0,
                        'italic' => false,
                    ],
                    [
                        'content' => '',
                        'colspan' => 3,
                        'italic' => false,
                    ],
                ],
            ],
        ];

        // fullTime must be set, but go to secure side ;-)
        if ($fullTime > 0) {
            $rows[] = [
                'cells' => [
                    [
                        'content' => '',
                        'colspan' => 2,
                        'italic' => false,
                    ],
                    [
                        'content' => $this->translator->trans('%percent%% of %duration%', [
                            '%percent%' => round(100 / $fullTime * $allPause),
                            '%duration%' => Duration::format($fullTime),
                        ]),
                        'colspan' => 0,
                        'italic' => false,
                    ],
                    [
                        'content' => '',
                        'colspan' => 3,
                        'italic' => false,
                    ],
                ],
            ];
        }

        return $rows;
    }

    /**
     * @return array<string, mixed>
     */
    private function cell(string $content): array
    {
        return [
            'content' => $content,
            'colspan' => 0,
            'italic' => false,
        ];
    }
}

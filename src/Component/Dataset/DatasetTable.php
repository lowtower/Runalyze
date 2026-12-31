<?php

declare(strict_types=1);

namespace App\Component\Dataset;

use App\Component\Activity\Weather\WeatherSource;
use App\Component\Html\TooltipRenderer;
use App\Component\Sport\SportDetails;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Markup;

/**
 * @author Hannes Christiansen
 */
class DatasetTable
{
    /**
     * Values that are visible at first glance, in the order of their display.
     *
     * @var list<DatasetKey>
     */
    private const array PRIMARY_KEYS = [
        DatasetKey::Setting,
        DatasetKey::Sport,
        DatasetKey::Title,
        DatasetKey::Distance,
        DatasetKey::Duration,
        DatasetKey::Pace,
        DatasetKey::Elevation,
        DatasetKey::Energy,
        DatasetKey::HeartrateAverage,
        DatasetKey::VO2maxIcon,
        DatasetKey::VO2maxValue,
        DatasetKey::Trimp,
    ];

    /**
     * @var list<DatasetKey>
     */
    protected array $ActiveKeys;

    /**
     * @var array<int, AbstractDatasetColumn>
     */
    private array $columns = [];

    /**
     * @var list<WeatherSource>
     */
    private array $weatherSources = [];

    /**
     * @var array<int, array<int, WeatherSource>>
     */
    private array $temperatureSummarySources = [];

    public function __construct(
        protected DatasetConfiguration $Configuration,
        private readonly TranslatorInterface $translator
    ) {
        $this->ActiveKeys = $this->Configuration->activeKeys();
    }

    /**
     * Columns with a position are visible at first glance, all others are additional details.
     *
     * @return list<array{label: string, short_label: string|Markup, position: int|null}>
     */
    public function columnLabels(): array
    {
        return array_map(function (DatasetKey $key): array {
            $column = $this->column($key);
            $position = array_search($key, self::PRIMARY_KEYS, true);

            return [
                'label' => $column->label(),
                'short_label' => $key === DatasetKey::Title ? '' : $column->shortLabel(),
                'position' => $position === false ? null : $position,
            ];
        }, $this->ActiveKeys);
    }

    /**
     * Data for templates/dataset/values.html.twig
     *
     * @param list<DatasetKey> $hiddenKeys
     * @return list<array{class: string, style: string, content: string|Markup|CellTemplate}>
     */
    public function cells(DatasetContext $context, array $hiddenKeys = [], bool $isSummary = false): array
    {
        $cells = array_map(
            fn (DatasetKey $key): array => in_array($key, $hiddenKeys, true) ? [
                'class' => '',
                'style' => '',
                'content' => '',
            ] : $this->cell($key, $context),
            $this->ActiveKeys
        );

        $footnoteIndex = null;
        $hasTemperature = false;
        foreach ($this->ActiveKeys as $index => $key) {
            $content = $cells[$index]['content'];
            if (! $key->isWeatherColumn() || $content === '' || ($content instanceof Markup && (string) $content === '')) {
                continue;
            }

            if ($key === DatasetKey::Temperature) {
                $hasTemperature = true;
            }

            // Prefer the weather icon, even when it follows other weather values.
            if ($footnoteIndex === null || $key === DatasetKey::Weather) {
                $footnoteIndex = $index;
            }
        }

        if ($footnoteIndex !== null) {
            $footnotes = $this->weatherFootnotesForRow($context, $isSummary, $hasTemperature);
            if ($footnotes !== []) {
                $cell = $cells[$footnoteIndex];
                $cells[$footnoteIndex] = [
                    'class' => $cell['class'],
                    'style' => $cell['style'],
                    'content' => new CellTemplate('dataset/column/weather_footnote.html.twig', [
                        'content' => $cell['content'],
                        'footnotes' => $footnotes,
                    ]),
                ];
            }
        }

        return $cells;
    }

    /**
     * @return array{class: string, style: string, content: string|Markup|CellTemplate}
     */
    private function cell(DatasetKey $key, DatasetContext $context): array
    {
        $column = $this->column($key);
        $valueStyle = $column->valueDependendCssStyle($context);

        return [
            'class' => trim($column->cssClass() . ' ' . ($valueStyle['class'] ?? '')),
            'style' => $this->Configuration->getStyle($key) . ($valueStyle['style'] ?? ''),
            'content' => $column->contentFor($context),
        ];
    }

    /**
     * @return list<int>
     */
    private function weatherFootnotesForRow(DatasetContext $context, bool $isSummary, bool $hasTemperature): array
    {
        if ($isSummary) {
            $numbers = [];
            if ($hasTemperature) {
                foreach ($this->temperatureSummarySources[$context->activity()->sportid()] ?? [] as $source) {
                    $numbers[] = $this->recordWeatherSource($source);
                }
            }
            sort($numbers);

            return $numbers;
        }

        $source = $context->weather()->source();
        if (! $source instanceof WeatherSource) {
            return [];
        }

        if ($hasTemperature) {
            $this->includeTemperatureSource($context, $source);
        }

        return [$this->recordWeatherSource($source)];
    }

    /**
     * Short activities only show an icon, but their temperatures still contribute to the summary.
     */
    public function includeWeatherSummarySource(DatasetContext $context): void
    {
        if (in_array(DatasetKey::Temperature, $this->ActiveKeys, true)
            && ! $context->weather()->temperature()->isEmpty()) {
            $source = $context->weather()->source();
            if ($source instanceof WeatherSource) {
                $this->includeTemperatureSource($context, $source);
            }
        }
    }

    private function includeTemperatureSource(DatasetContext $context, WeatherSource $source): void
    {
        if ($context->activity()->duration() > 0) {
            $this->temperatureSummarySources[$context->activity()->sportid()][$source->value] = $source;
        }
    }

    private function recordWeatherSource(WeatherSource $source): int
    {
        $index = array_search($source, $this->weatherSources, true);
        if ($index === false) {
            $this->weatherSources[] = $source;
            $index = count($this->weatherSources) - 1;
        }

        return $index + 1;
    }

    public function weatherAttribution(): ?Markup
    {
        if ($this->weatherSources === []) {
            return null;
        }

        $credits = [];
        foreach ($this->weatherSources as $index => $source) {
            $credits[] = '<sup>[' . ($index + 1) . ']</sup> ' . $source->getAttribution($this->translator);
        }

        return new Markup(sprintf($this->translator->trans('Source of weather data: %s'), implode('; ', $credits)), 'UTF-8');
    }

    private function column(DatasetKey $key): AbstractDatasetColumn
    {
        return $this->columns[$key->value] ??= $key->column($this->translator);
    }

    public function shortLinkIcon(DatasetContext $context): Markup
    {
        $sport = $context->hasSport() ? $context->sport() : new SportDetails();

        return new Markup($context->linker()->codeWithSportIcon($sport, TooltipRenderer::POSITION_RIGHT), 'UTF-8');
    }
}

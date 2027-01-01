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
     * @var list<DatasetKey>
     */
    protected array $ActiveKeys;

    /**
     * @var array<int, AbstractDatasetColumn>
     */
    private array $columns = [];

    /**
     * @var array<int, true> indexes of the columns that have a value in at least one row
     */
    private array $usedIndexes = [];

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
        $this->ActiveKeys = $this->orderedKeys($this->Configuration->activeKeys());
    }

    /**
     * The symbol of the sport and the title come first and the menu last, all others keep the order of the account.
     *
     * @param list<DatasetKey> $keys
     * @return list<DatasetKey>
     */
    private function orderedKeys(array $keys): array
    {
        if (in_array(DatasetKey::VO2maxIcon, $keys, true) && in_array(DatasetKey::VO2maxValue, $keys, true)) {
            $keys = array_values(array_filter($keys, static fn (DatasetKey $key): bool => $key !== DatasetKey::VO2maxIcon));
            array_splice($keys, (int) array_search(DatasetKey::VO2maxValue, $keys, true), 0, [DatasetKey::VO2maxIcon]);
        }

        usort($keys, static fn (DatasetKey $a, DatasetKey $b): int => self::rank($a) <=> self::rank($b));

        return $keys;
    }

    private static function rank(DatasetKey $key): int
    {
        return match ($key) {
            DatasetKey::Sport => 0,
            DatasetKey::Title => 1,
            DatasetKey::Setting => 3,
            default => 2,
        };
    }

    /**
     * Columns with at least one value, so the cells of all rows have to be created before.
     * The keys are the indexes of the cells. A column without a heading shares the one of the column before.
     *
     * @return array<int, array{label: string, heading: string|Markup|null, role: 'sport'|'title'|'value'|'menu', is_text: bool}>
     */
    public function columns(): array
    {
        $columns = [];
        $previousKey = null;
        foreach (array_intersect_key($this->ActiveKeys, $this->usedIndexes) as $index => $key) {
            $column = $this->column($key);
            $columns[$index] = [
                'label' => $column->label(),
                'heading' => $key === DatasetKey::VO2maxValue && $previousKey === DatasetKey::VO2maxIcon ? null : $column->shortLabel(),
                'role' => match ($key) {
                    DatasetKey::Sport => 'sport',
                    DatasetKey::Title => 'title',
                    DatasetKey::Setting => 'menu',
                    default => 'value',
                },
                'is_text' => $column->isText(),
            ];
            $previousKey = $key;
        }

        return $columns;
    }

    /**
     * Data for templates/dataset/table.html.twig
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

        foreach ($cells as $index => $cell) {
            if ($cell['content'] instanceof CellTemplate || (string) $cell['content'] !== '') {
                $this->usedIndexes[$index] = true;
            }
        }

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

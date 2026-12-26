<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset;

use Runalyze\Bundle\CoreBundle\Component\Html\TooltipRenderer;
use Runalyze\Bundle\CoreBundle\Component\Sport\SportDetails;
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

    public function __construct(
        protected DatasetConfiguration $Configuration,
        private readonly TranslatorInterface $translator
    ) {
        $this->ActiveKeys = $this->Configuration->activeKeys();
    }

    public function numColumns(): int
    {
        return count($this->ActiveKeys);
    }

    /**
     * @return list<array{label: string, short_label: Markup}> labels can contain HTML
     */
    public function columnLabels(): array
    {
        return array_map(function (DatasetKey $key): array {
            $column = $this->column($key);

            return [
                'label' => $column->label(),
                'short_label' => new Markup($column->shortLabel(), 'UTF-8'),
            ];
        }, $this->ActiveKeys);
    }

    /**
     * Data for templates/dataset/cells.html.twig
     *
     * @param list<DatasetKey> $hiddenKeys
     * @return list<array{class: string, style: string, content: string|Markup|CellTemplate}>
     */
    public function cells(DatasetContext $context, array $hiddenKeys = []): array
    {
        return array_map(
            fn (DatasetKey $key): array => in_array($key, $hiddenKeys, true) ? [
                'class' => '',
                'style' => '',
                'content' => '',
            ] : $this->cell($key, $context),
            $this->ActiveKeys
        );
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

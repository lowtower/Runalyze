<?php

namespace Runalyze\Bundle\CoreBundle\Component\Dataset;

use Runalyze\Bundle\CoreBundle\Component\Dataset\Column\Distance;
use Runalyze\Bundle\CoreBundle\Component\Html\ActionIcon;
use Runalyze\Bundle\CoreBundle\Component\Html\TooltipRenderer;
use Runalyze\Bundle\CoreBundle\Component\Sport\SportDetails;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Dataset table
 *
 * @author Hannes Christiansen
 */
class DatasetTable
{
    /**
     * @var list<DatasetKey>
     */
    protected array $ActiveKeys;

    /**
     * Boolean flag to automatically set distance comparison
     */
    protected bool $AutomaticDistanceComparison = false;

    /**
     * @var float [km]
     */
    protected float $LastDistance = 0.0;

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

    /**
     * This does only work, if <code>codeForColumns()</code> is called in
     * respective order.
     */
    public function activateAutomaticDistanceComparison(): void
    {
        $this->AutomaticDistanceComparison = true;
    }

    public function numColumns(): int
    {
        return count($this->ActiveKeys);
    }

    /**
     * @param string $icon optional icon instead of text
     */
    public function codeForColumnLabels(string $icon = ''): string
    {
        $Code = '';
        foreach ($this->ActiveKeys as $key) {
            $column = $this->column($key);
            $Header = $icon ?: $column->shortLabel();

            $Header = TooltipRenderer::wrap($Header, $column->label(), doubleEncode: false, renderEmpty: true);

            $Code .= '<td>' . $Header . '</td>';
        }

        return $Code;
    }

    /**
     * @param list<DatasetKey> $hiddenKeys
     */
    public function codeForColumns(DatasetContext $context, array $hiddenKeys = []): string
    {
        $Code = '';

        if ($this->AutomaticDistanceComparison) {
            $context->setData(Distance::KEY_DISTANCE_COMPARISON, $this->LastDistance);
            $this->LastDistance = $context->activity()
                ->distance() ?? 0.0;
        }

        foreach ($this->ActiveKeys as $key) {
            if (in_array($key, $hiddenKeys, true)) {
                $Code .= '<td></td>';
            } else {
                $column = $this->column($key);

                // css style via class
                $class = $column->cssClass();
                // css style from the configuration
                $style = $this->Configuration->getStyle($key);
                // css class&style depending on values
                $valueClassStyle = $column->valueDependendCssStyle($context);
                if ($valueClassStyle !== null) {
                    $class = $class . ' ' . $valueClassStyle['class'];
                    $style .= $valueClassStyle['style'];
                }

                $class = ($class !== '') ? ' class="' . $class . '"' : '';
                $style = ($style !== '') ? ' style="' . htmlspecialchars($style, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"' : '';

                $Code .= '<td' . $class . $style . '>' . $column->stringFor($context) . '</td>';
            }
        }

        return $Code;
    }

    private function column(DatasetKey $key): AbstractDatasetColumn
    {
        return $this->columns[$key->value] ??= $key->column($this->translator);
    }

    public function codeForPublicIcon(DatasetContext $context): string
    {
        if ($context->activity()->isPublic()) {
            return '<td class="link">' . ActionIcon::ADD_GREEN . '</td>';
        }

        return '<td></td>';
    }

    public function codeForShortLink(DatasetContext $context): string
    {
        $sport = $context->hasSport() ? $context->sport() : new SportDetails();

        return $context->linker()
            ->codeWithSportIcon($sport, TooltipRenderer::POSITION_RIGHT);
    }
}

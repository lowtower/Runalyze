<?php

namespace Runalyze\Bundle\CoreBundle\Component\Dataset;

use Runalyze\Bundle\CoreBundle\Component\Html\ActionIcon;
use Runalyze\Bundle\CoreBundle\Component\Html\TooltipRenderer;
use Runalyze\Dataset\Keys;
use Runalyze\Model\Sport;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Dataset table
 *
 * @author Hannes Christiansen
 */
class DatasetTable
{
    /**
     * @var int[]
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
    private array $keys = [];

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
        foreach ($this->ActiveKeys as $keyid) {
            $Key = $this->keys[$keyid] ??= Keys::get($keyid, $this->translator);
            $Header = $icon ?: $Key->shortLabel();

            $Header = TooltipRenderer::wrap($Header, $Key->label(), doubleEncode: false, renderEmpty: true);

            $Code .= '<td>' . $Header . '</td>';
        }

        return $Code;
    }

    /**
     * @param int[] $hiddenKeys
     */
    public function codeForColumns(DatasetContext $context, array $hiddenKeys = []): string
    {
        $Code = '';

        if ($this->AutomaticDistanceComparison) {
            $context->setData(Keys\Distance::KEY_DISTANCE_COMPARISON, $this->LastDistance);
            $this->LastDistance = $context->activity()
                ->distance() ?? 0.0;
        }

        foreach ($this->ActiveKeys as $keyid) {
            if (in_array($keyid, $hiddenKeys)) {
                $Code .= '<td></td>';
            } else {
                $Key = $this->keys[$keyid] ??= Keys::get($keyid, $this->translator);

                // css style via class
                $class = ($Key->cssClass() != '') ? $Key->cssClass() : '';
                // css style from the configuration
                $style = $this->Configuration->getStyle($keyid);
                // css class&style depending on values
                $valueClassStyle = $Key->valueDependendCssStyle($context);
                if ($valueClassStyle !== null) {
                    $class = $class . ' ' . $valueClassStyle['class'];
                    $style .= $valueClassStyle['style'];
                }

                $class = ($class !== '') ? ' class="' . $class . '"' : '';
                $style = ($style !== '') ? ' style="' . $style . '"' : '';

                $Code .= '<td' . $class . $style . '>' . $Key->stringFor($context) . '</td>';
            }
        }

        return $Code;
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
        $sport = $context->hasSport() ? $context->sport() : new Sport\Entity([]);

        return $context->linker()
            ->codeWithSportIcon($sport, TooltipRenderer::POSITION_RIGHT);
    }
}

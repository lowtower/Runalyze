<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Box;

use Twig\Markup;

/**
 * The template escapes all texts, trusted HTML has to be passed as `Markup`.
 *
 * @author Hannes Christiansen
 */
class BoxedValue
{
    private bool $AsFloatingBlock = false;

    /**
     * e.g. "w10", "w25", "w33", "w50"
     */
    private string $AsFloatingBlockClass = '';

    private string $AsFloatingBlockWidth = '';

    /**
     * @param string|list<array{text: string, url: string|null}> $Value a text or a list of texts with optional links
     * @param string $Icon trusted HTML, see `IconRenderer`
     */
    public function __construct(
        private readonly string|array $Value = '',
        private readonly string $Unit = '',
        private readonly string|Markup $Info = '',
        private string $Icon = '',
        private readonly string $Glossary = ''
    ) {}

    /**
     * @return string "-" for missing values and zero
     */
    public static function valueOrDash(float|int|string|null $value): string
    {
        return $value === null || $value === '' || (is_numeric($value) && (float) $value === 0.0) ? '-' : (string) $value;
    }

    /**
     * @param string $Icon trusted HTML, see `IconRenderer`
     */
    protected function setIcon(string $Icon): void
    {
        $this->Icon = $Icon;
    }

    /**
     * Multiple classes can be set, e.g. "w100 flexible-height".
     *
     * @param string $widthClass e.g. "w25", "w33", "w50"
     */
    public function defineAsFloatingBlock(string $widthClass): void
    {
        $this->AsFloatingBlock = true;
        $this->AsFloatingBlockClass = $widthClass;
    }

    public function defineAsFloatingBlockWithFixedWidth(int $numberOfBlocks): void
    {
        $this->AsFloatingBlock = true;
        $this->AsFloatingBlockWidth = round(100 / $numberOfBlocks, 2) . '%';
    }

    /**
     * Data for the twig template `activity/training_view/boxed_value.html.twig`
     *
     * @return array<string, mixed>
     */
    public function templateData(): array
    {
        return [
            'floating' => $this->AsFloatingBlock,
            'floating_class' => $this->AsFloatingBlockClass,
            'floating_width' => $this->AsFloatingBlockWidth,
            'icon' => $this->Icon === '' ? null : new Markup($this->Icon, 'UTF-8'),
            'value' => $this->Value,
            'unit' => $this->Unit,
            'info' => $this->Info,
            'glossary' => $this->Glossary,
        ];
    }
}

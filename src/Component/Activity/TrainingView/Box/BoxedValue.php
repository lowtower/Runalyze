<?php

declare(strict_types=1);

namespace App\Component\Activity\TrainingView\Box;

use Twig\Markup;

/**
 * The template escapes all texts, trusted HTML has to be passed as `Markup`.
 *
 * @author Hannes Christiansen
 */
class BoxedValue
{
    private bool $usesFullWidth = false;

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
     * For long texts, other values share a row
     */
    public function useFullWidth(): void
    {
        $this->usesFullWidth = true;
    }

    public function isEmpty(): bool
    {
        return in_array($this->Value, ['', '-', []], true);
    }

    /**
     * Data for the twig template `activity/training_view/boxed_value.html.twig`
     *
     * @return array<string, mixed>
     */
    public function templateData(): array
    {
        return [
            'full_width' => $this->usesFullWidth,
            'icon' => $this->Icon === '' ? null : new Markup($this->Icon, 'UTF-8'),
            'value' => $this->Value,
            'unit' => $this->Unit,
            'info' => $this->Info,
            'glossary' => $this->Glossary,
        ];
    }
}

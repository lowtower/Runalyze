<?php

namespace Runalyze\View;

class RpeColor
{
    public const array LEVEL_COLORS = [
        '#225ea8', // 1
        '#41b6c4', // 2
        '#41b6c4', // 3
        '#a1dab4', // 4
        '#a1dab4', // 5
        '#fecc5c', // 6
        '#fecc5c', // 7
        '#fd8d3c', // 8
        '#fd8d3c', // 9
        '#e31a1c',  // 10
    ];

    /**
     * @var int<1, 10>|null
     */
    protected ?int $Value = null;

    /**
     * @param int|null $value
     */
    public function __construct($value = null)
    {
        $this->setValue($value);
    }

    /**
     * @param int|null $value
     */
    public function setValue($value): self
    {
        $value = is_numeric($value) ? (int) $value : 0;
        $this->Value = $value >= 1 && $value <= 10 ? $value : null;

        return $this;
    }

    public function value(): ?int
    {
        return $this->Value;
    }

    public function borderColor(): string
    {
        if ($this->Value !== null) {
            return self::LEVEL_COLORS[$this->Value - 1];
        }

        return 'transparent';
    }

    /**
     * @codeCoverageIgnore
     */
    public function string(): string
    {
        if ($this->Value === null) {
            return '';
        }

        return '<span class="rpe-icon" style="border-color:' . $this->borderColor() . ';">' . $this->Value . '</span>';
    }
}

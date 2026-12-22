<?php

declare(strict_types=1);

namespace Runalyze\View\Icon;

class EffectiveVO2maxIcon extends \Runalyze\View\Icon
{
    public const string BASE_CLASS = 'vo2max-icon small';

    public const string DIRECTION_UP = 'fa-arrow-up';

    public const string DIRECTION_UP_HALF = 'fa-arrow-up  fa-rotate-45';

    public const string DIRECTION_RIGHT = 'fa-arrow-right';

    public const string DIRECTION_DOWN_HALF = 'fa-arrow-right  fa-rotate-45';

    public const string DIRECTION_DOWN = 'fa-arrow-down';

    protected bool $IsTransparent = false;

    protected string $Direction = '';

    public function __construct(
        ?float $value = null,
        float $currentShape = 0.0
    ) {
        parent::__construct(self::BASE_CLASS);

        if ($value !== null) {
            $this->setDirectionBasedOn($value, $currentShape);
            $this->setTooltipFor($value);
        }
    }

    protected function setTooltipFor(float $value): void
    {
        $this->setTooltip('VO<sub>2</sub>max: ' . number_format($value, 2));
    }

    protected function setDirectionBasedOn(float $value, float $currentShape): void
    {
        $diff = $value - $currentShape;

        if ($diff > 3.0) {
            $this->setUp();
        } elseif ($diff > 1.0) {
            $this->setUpHalf();
        } elseif ($diff > -1.0) {
            $this->setRight();
        } elseif ($diff > -3.0) {
            $this->setDownHalf();
        } else {
            $this->setDown();
        }
    }

    public function setTransparent(): void
    {
        $this->IsTransparent = true;
    }

    public function setUp(): void
    {
        $this->Direction = self::DIRECTION_UP;
    }

    public function setUpHalf(): void
    {
        $this->Direction = self::DIRECTION_UP_HALF;
    }

    public function setRight(): void
    {
        $this->Direction = self::DIRECTION_RIGHT;
    }

    public function setDownHalf(): void
    {
        $this->Direction = self::DIRECTION_DOWN_HALF;
    }

    public function setDown(): void
    {
        $this->Direction = self::DIRECTION_DOWN;
    }

    public function code(): string
    {
        $this->FontAwesomeName = self::BASE_CLASS . ' ' . $this->Direction;

        if ($this->IsTransparent) {
            $this->FontAwesomeName .= ' unimportant';
        }

        return parent::code();
    }
}

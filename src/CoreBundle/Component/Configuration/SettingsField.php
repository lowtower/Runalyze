<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Configuration;

use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\Boolean;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\Parameter;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\Select;
use Runalyze\Bundle\CoreBundle\Services\ReloadFlag;
use Twig\Markup;

final readonly class SettingsField
{
    public function __construct(
        public string $name,
        public Parameter $parameter,
        public string|Markup $label,
        public string $tooltip = '',
        public int $reloadFlag = ReloadFlag::NONE,
        public string $unit = '',
        public string $size = 'small-size'
    ) {}

    public function getKind(): string
    {
        return match (true) {
            $this->parameter instanceof Select => 'select',
            $this->parameter instanceof Boolean => 'checkbox',
            default => 'text',
        };
    }

    public function getValue(): string
    {
        return $this->parameter->valueAsString();
    }

    public function isChecked(): bool
    {
        return $this->parameter instanceof Boolean && $this->parameter->value();
    }

    /**
     * @return list<array{value: string, label: string, selected: bool}>
     */
    public function getChoices(): array
    {
        if (! $this->parameter instanceof Select) {
            return [];
        }

        $choices = [];
        foreach ($this->parameter->options() as $key => $label) {
            $choices[] = [
                'value' => (string) $key,
                'label' => $label,
                'selected' => (string) $key === $this->getValue(),
            ];
        }

        return $choices;
    }

    /**
     * @return bool true if the value has changed
     */
    public function update(bool|int|float|string|null $value): bool
    {
        $previous = $this->parameter->value();
        $this->parameter->set($value);

        return $previous != $this->parameter->value();
    }
}

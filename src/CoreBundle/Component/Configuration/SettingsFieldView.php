<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Configuration;

use LogicException;
use Runalyze\Configuration\Handle;
use Runalyze\Parameter\Boolean;
use Runalyze\Parameter\Select;
use Runalyze\Parameter\SelectRow;

final readonly class SettingsFieldView
{
    /**
     * @param list<array{value: string, label: string, selected: bool}> $choices
     */
    private function __construct(
        public string $name,
        public string $label,
        public string $tooltip,
        public string $kind,
        public string $value,
        public bool $checked,
        public array $choices,
        public string $layout,
        public string $size,
        public string $unit
    ) {}

    /**
     * @param array<string, mixed> $options
     * @param array<int, string>|null $rowOptions
     * @throws LogicException
     */
    public static function fromHandle(Handle $handle, array $options = [], ?array $rowOptions = null): self
    {
        $parameter = $handle->object();
        $value = $parameter->valueAsString();
        $choices = [];
        if ($parameter instanceof Select) {
            if ($parameter instanceof SelectRow && $rowOptions === null) {
                throw new LogicException('Settings row choices must be provided explicitly.');
            }

            foreach ($parameter instanceof SelectRow ? $rowOptions : $parameter->options() as $key => $label) {
                $choices[] = [
                    'value' => (string) $key,
                    'label' => (string) $label,
                    'selected' => (string) $key === $value,
                ];
            }
        }

        $layout = (string) (($options['layout'] ?? '') ?: 'w100 block');
        $css = (string) ($options['css'] ?? '');

        return new self(
            $handle->key(),
            (string) ($options['label'] ?? $handle->key()),
            (string) ($options['tooltip'] ?? ''),
            match (true) {
                $parameter instanceof Select => 'select',
                $parameter instanceof Boolean => 'checkbox',
                default => 'text',
            },
            $value,
            $parameter instanceof Boolean && (bool) $handle->value(),
            $choices,
            trim($layout . ' ' . $css),
            (string) (($options['size'] ?? '') ?: 'small-size'),
            (string) ($options['unit'] ?? '')
        );
    }
}

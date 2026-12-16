<?php

/**
 * This file contains class::FieldFactory
 * @package Runalyze\Configuration
 */

namespace Runalyze\Configuration;

use LogicException;
use Runalyze\Bundle\CoreBundle\Component\Html\TooltipRenderer;
use Runalyze\Parameter\Boolean;
use Runalyze\Parameter\Select;
use Runalyze\Parameter\SelectRow;

/**
 * @author Hannes Christiansen
 * @package Runalyze\Configuration
 */
class FieldFactory
{
    /**
     * @param array<string, mixed> $options
     * @param array<int, string>|null $rowOptions
     * @throws LogicException
     */
    public function FieldFor(Handle $Handle, array $options = [], ?array $rowOptions = null): \FormularField
    {
        $options = array_merge([
            'label' => $Handle->key(),
            'tooltip' => '',
            'unit' => '',
            'size' => '',
            'css' => '',
            'layout' => '',
        ], $options);

        $label = ! empty($options['tooltip']) ? TooltipRenderer::wrap($options['label'], $options['tooltip']) : $options['label'];

        $Field = $this->createFieldFor($Handle, $label, $rowOptions);
        $this->setAttributesToField($Field, $options);

        return $Field;
    }

    /**
     * @param array<int, string>|null $rowOptions
     * @throws LogicException
     */
    private function createFieldFor(Handle $Handle, string $label, ?array $rowOptions): \FormularField
    {
        $Parameter = $Handle->object();

        if ($Parameter instanceof Select) {
            if ($Parameter instanceof SelectRow && $rowOptions === null) {
                throw new LogicException('Settings row choices must be provided explicitly.');
            }

            $Field = new \FormularSelectBox($Handle->key(), $label, $Handle->value(), readPost: false);
            $Field->setOptions($Parameter instanceof SelectRow ? $rowOptions : $Parameter->options());

            return $Field;
        }

        if ($Parameter instanceof Boolean) {
            $Field = new \FormularCheckbox($Handle->key(), $label, $Handle->value(), readPost: false);
            $Field->addHiddenSentValue();

            return $Field;
        }

        return new \FormularInput($Handle->key(), $label, $Handle->object()->valueAsString(), readPost: false);
    }

    /**
     * @param array<string, mixed> $options
     */
    private function setAttributesToField(\FormularField $Field, array &$options): void
    {
        if (! empty($options['unit']) && method_exists($Field, 'setUnit')) {
            $Field->setUnit($options['unit']);
        }

        if (! empty($options['size']) && method_exists($Field, 'setSize')) {
            $Field->setSize($options['size']);
        }

        if (! empty($options['css'])) {
            $Field->addLayoutClass($options['css']);
        }

        if (! empty($options['layout'])) {
            $Field->setLayout($options['layout']);
        }
    }
}

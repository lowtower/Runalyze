<?php

/**
 * This file contains class::FieldFactory
 * @package Runalyze\Configuration
 */

namespace Runalyze\Configuration;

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
     */
    private function createFieldFor(Handle $Handle, string $label, ?array $rowOptions): \FormularField
    {
        $Parameter = $Handle->object();

        if ($Parameter instanceof SelectRow) {
            if ($rowOptions !== null) {
                $Field = new \FormularSelectBox($Handle->key(), $label, $Handle->value(), readPost: false);
                $Field->setOptions($rowOptions);

                return $Field;
            }

            $Field = new \FormularSelectDb($Handle->key(), $label, $Handle->value(), readPost: false);
            $Field->loadOptionsFrom($Parameter->table(), $Parameter->column());

            return $Field;
        }

        if ($Parameter instanceof Select) {
            $Field = new \FormularSelectBox($Handle->key(), $label, $Handle->value(), readPost: false);
            $Field->setOptions($Parameter->options());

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

<?php

/**
 * This file contains class::Set
 * @package Runalyze\Parameter
 */

namespace Runalyze\Parameter;

use Runalyze\Parameter;

/**
 * Array
 * @author Hannes Christiansen
 * @package Runalyze\Parameter
 */
class Set extends \Runalyze\Parameter
{
    /**
     * Separator
     */
    public const string SEPARATOR = ',';

    /**
     * @param array<int, string> $array
     */
    public static function arrayToString(array $array): string
    {
        $string = '';
        $stringLength = 0;
        $separatorLength = strlen(self::SEPARATOR);

        foreach (array_reverse($array) as $value) {
            $valueLength = strlen($value);

            if ($stringLength === 0 && $valueLength <= Parameter::MAX_LENGTH) {
                $string = $value;
            } elseif ($stringLength + $separatorLength + $valueLength <= Parameter::MAX_LENGTH) {
                $string = $value . self::SEPARATOR . $string;
                $stringLength += $separatorLength;
            } else {
                break;
            }

            $stringLength += $valueLength;
        }

        return $string;
    }

    /**
     * Construct
     * @param array<string, mixed> $options [optional]
     * @param array<int, string> $default
     */
    public function __construct(array $default, array $options = [])
    {
        parent::__construct($default, $options);
    }

    /**
     * @param string $valueAsString new value
     */
    public function setFromString(string $valueAsString): void
    {
        $this->set(($valueAsString === 'true'));

        $valueAsArray = [];

        if ($valueAsString !== '') {
            $valueAsArray = explode(self::SEPARATOR, $valueAsString);

            foreach ($valueAsArray as $key => $value) {
                $valueAsArray[$key] = trim($value);
            }
        }

        $this->set($valueAsArray);
    }

    public function valueAsString(): string
    {
        return self::arrayToString($this->value());
    }

    /**
     * @param mixed $value
     */
    public function append($value): void
    {
        $array = $this->value();
        $array[] = $value;

        $this->set($array);
    }
}

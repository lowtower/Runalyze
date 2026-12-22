<?php

declare(strict_types=1);

use Runalyze\Bundle\CoreBundle\Component\Html\TooltipRenderer;

/**
 * Class for all helper-functions previously done by functions.php
 * @author Hannes Christiansen
 * @package Runalyze
 */
class Helper
{
    private const int DEFAULT_CUT_LENGTH = 29;

    /**
     * Trim all values of an array
     * @param array<int|string, string> $array
     * @return array<int|string, string>
     */
    public static function arrayTrim(array $array): array
    {
        array_walk($array, trimValuesForArray(...));

        return $array;
    }

    /**
     * Round to the next lowest factor of $roundForInt
     */
    public static function floorFor(float $numberToRound, int $roundForInt): int
    {
        return (int) ($roundForInt * floor($numberToRound / $roundForInt));
    }

    /**
     * Round to the next highest factor of $roundForInt
     */
    public static function ceilFor(float $numberToRound, int $roundForInt): int
    {
        return (int) ($roundForInt * ceil($numberToRound / $roundForInt));
    }

    /**
     * Get a leading 0 if $int is lower than 10
     */
    public static function TwoNumbers(int $int): string
    {
        return ($int < 10) ? '0' . $int : (string) $int;
    }

    /**
     * Get a special $string if $var is not set
     * @param string $string string to be displayed instead, default: ?
     */
    public static function Unknown(mixed $var, string $string = '?'): mixed
    {
        if (! isset($var) || $var == null) {
            return $string;
        }

        if ((is_numeric($var) && $var != 0) || (! is_numeric($var) && $var != '')) {
            return is_scalar($var) ? (string) $var : $var;
        }

        return $string;
    }

    /**
     * Cut a string if it is longer than $cut (default 29 characters)
     */
    public static function Cut(string $text, int $cut = 0): string
    {
        if ($cut === 0) {
            $cut = self::DEFAULT_CUT_LENGTH;
        }

        if (mb_strlen($text) >= $cut) {
            return TooltipRenderer::wrap(htmlspecialchars(mb_substr($text, 0, $cut - 3)) . '...', $text);
        }

        return htmlspecialchars($text);
    }

    /**
     * Replace every comma with a point
     */
    public static function CommaToPoint(string $string): string
    {
        return str_replace(',', '.', $string);
    }
}

/**
 * Trimmer function for array_walk
 */
function trimValuesForArray(string &$value): void
{
    $value = trim($value);
}

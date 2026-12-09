<?php

declare(strict_types=1);

use Runalyze\Bundle\CoreBundle\Component\Html\TooltipRenderer;
use Runalyze\Configuration;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Class for all helper-functions previously done by functions.php
 * @author Hannes Christiansen
 * @package Runalyze
 */
class Helper
{
    /**
     * Trim all values of an array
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
     * Cut a string if it is longer than $cut (default CUT_LENGTH)
     */
    public static function Cut(string $text, int $cut = 0): string
    {
        if ($cut === 0) {
            $cut = CUT_LENGTH;
        }

        if (mb_strlen($text) >= $cut) {
            return TooltipRenderer::wrap(mb_substr($text, 0, $cut - 3) . '...', $text);
        }

        return $text;
    }

    /**
     * Replace every comma with a point
     */
    public static function CommaToPoint(string $string): string
    {
        return str_replace(',', '.', $string);
    }

    public static function recalculateHFmaxAndHFrest(TranslatorInterface $translator): void
    {
        self::recalculateHFmax($translator);
        self::recalculateHFrest($translator);
    }

    public static function recalculateHFmax(TranslatorInterface $translator): int
    {
        $HF_MAX = self::calculateHFmax();

        Configuration::Data($translator)->updateHRmax($HF_MAX);

        return $HF_MAX;
    }

    /**
     * Get the HFmax from user-table
     */
    private static function calculateHFmax(): int
    {
        // TODO: Move to class::UserData - possible problem in loading order?
        $userdata = DB::getInstance()->query('SELECT `pulse_max` FROM `' . PREFIX . 'user` WHERE `pulse_max` > 0 AND accountid = ' . SessionAccountHandler::getId() . ' ORDER BY `time` DESC LIMIT 1')->fetch();

        if ($userdata === false || $userdata['pulse_max'] == 0) {
            return 200;
        }

        return (int) $userdata['pulse_max'];
    }

    public static function recalculateHFrest(TranslatorInterface $translator): int
    {
        $HF_REST = self::calculateHFrest();

        Configuration::Data($translator)->updateHRrest($HF_REST);

        return $HF_REST;
    }

    /**
     * Get the HFrest from user-table
     */
    private static function calculateHFrest(): int
    {
        // TODO: Move to class::UserData - possible problem in loading order?
        $userdata = DB::getInstance()->query('SELECT `pulse_rest` FROM `' . PREFIX . 'user` WHERE `pulse_rest` > 0 AND accountid = ' . SessionAccountHandler::getId() . ' ORDER BY `time` DESC LIMIT 1')->fetch();

        if ($userdata === false) {
            return 60;
        }

        return (int) $userdata['pulse_rest'];
    }
}

/**
 * Trimmer function for array_walk
 */
function trimValuesForArray(string &$value): void
{
    $value = trim($value);
}

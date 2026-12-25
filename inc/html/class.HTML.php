<?php

declare(strict_types=1);

/**
 * This file contains class::HTML
 * @package Runalyze\HTML
 */

/**
 * Class: HTML
 *
 * @author Hannes Christiansen
 * @package Runalyze\HTML
 */
class HTML
{
    /**
     * Wrap string in td-tag
     * @param string $string string for td-tag
     * @param string $class optional css class
     * @param string $style optional css inline style
     */
    public static function td(string $string, string $class = '', string $style = ''): string
    {
        if ($class !== '') {
            $class = ' class="' . $class . '"';
        }

        if ($style !== '') {
            $style = ' style="' . $style . '"';
        }

        return '<td' . $class . $style . '>' . $string . '</td>';
    }

    /**
     * Wrap a string into p-tag with class="info"
     */
    public static function info(string $string): string
    {
        return '<p class="info">' . $string . '</p>';
    }

    /**
     * Wrap a string into p-tag with class="error"
     */
    public static function error(string $string): string
    {
        return '<p class="error">' . $string . '</p>';
    }

    /**
     * Wrap a string into p-tag with class="warning"
     */
    public static function warning(string $string): string
    {
        return '<p class="warning">' . $string . '</p>';
    }

    /**
     * Wrap a string into p-tag with class="okay"
     */
    public static function okay(string $string): string
    {
        return '<p class="okay">' . $string . '</p>';
    }
}

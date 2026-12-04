<?php

/**
 * This file contains class::Messages
 * @package Runalyze\Configuration
 */

namespace Runalyze\Configuration;

use Ajax;
use ConfigTabs;
use HTML;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Configuration messages
 *
 * Pure static class for displaying hints in the configuration form.
 * @author Hannes Christiansen
 * @package Runalyze\Configuration
 */
class Messages
{
    /**
     * Hint: use cleanup tool
     */
    public static function useCleanup(TranslatorInterface $translator): void
    {
        // TODO: provide a link for the tool
        $link = '<em>' . $translator->trans('Database cleanup') . '</em>';
        self::addWarning(sprintf($translator->trans('You can now use the %s to recalculate the concerning values.'), $link));
    }

    /**
     * Hint: change sports configuration
     */
    public static function adjustPacesInSportsConfiguration(TranslatorInterface $translator): void
    {
        $link = Ajax::window('<a href="' . ConfigTabs::$CONFIG_URL . '?key=config_tab_sports">' . $translator->trans('sports configuration') . '</a>');

        self::addWarning(
            sprintf($translator->trans('You may want to adjust pace units in %s. They are not changed automatically.'), $link)
        );
    }

    /**
     * Add message: value recalculated
     * @param string $what
     * @param string $newValue
     * @param string $oldValue
     */
    public static function addValueRecalculated(TranslatorInterface $translator, $what, $newValue, $oldValue): void
    {
        self::addInfo(
            sprintf($translator->trans('%s has been recalculated. New value: <strong>%s</strong> (old value: %s)'), $what, $newValue, $oldValue)
        );
    }

    private static function addWarning(string $message): void
    {
        ConfigTabs::addMessage(HTML::warning($message));
    }

    private static function addInfo(string $message): void
    {
        ConfigTabs::addMessage(HTML::info($message));
    }
}

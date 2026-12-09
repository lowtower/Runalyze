<?php

/**
 * This file contains class::Context
 * @package Runalyze
 */

namespace Runalyze;

use Runalyze\Translation\TranslatorRegistry;
use SessionAccountHandler;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Currently a static container of widely used objects.
 *
 * This static container is used over a real dependency injection container
 * or service locator due to missing code completion and due to the fact that
 * Runalyze is not using hundreds of these nearly global dependencies.
 *
 * @author Hannes Christiansen
 * @package Runalyze
 */
class Context
{
    private static array $Objects = [];

    public static function Athlete(?TranslatorInterface $translator = null): \Runalyze\Athlete
    {
        $translator ??= TranslatorRegistry::translator();

        self::$Objects['athlete'] ??= new Athlete(
            SessionAccountHandler::getGender(),
            Configuration::Data($translator)->HRmax(),
            Configuration::Data($translator)->HRrest(),
            null,
            SessionAccountHandler::getBirthYear(),
            Configuration::Data($translator)->vo2max()
        );

        return self::$Objects['athlete'];
    }

    public static function Factory(?TranslatorInterface $translator = null): \Runalyze\Model\Factory
    {
        $translator ??= TranslatorRegistry::translator();

        self::$Objects['factory'] ??= new Model\Factory(
            SessionAccountHandler::getId(),
            $translator
        );

        return self::$Objects['factory'];
    }

    /**
     * Clear internal cache
     */
    public static function reset(): void
    {
        self::$Objects = [];
    }
}

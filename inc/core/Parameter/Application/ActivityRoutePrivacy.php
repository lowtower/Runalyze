<?php

declare(strict_types=1);

/**
 * This file contains class::ActivityRoutePrivacy
 * @package Runalyze\Parameter\Application
 */

namespace Runalyze\Parameter\Application;

use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Activity route privacy
 * @author Hannes Christiansen
 * @package Runalyze\Parameter\Application
 */
class ActivityRoutePrivacy extends \Runalyze\Parameter\Select
{
    /**
     * Show route: never
     */
    public const string NEVER = 'never';

    /**
     * Show route: for races
     */
    public const string RACE = 'race';

    /**
     * Show route: always
     */
    public const string ALWAYS = 'always';

    private readonly TranslatorInterface $translator;

    /**
     * Construct
     */
    public function __construct(
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        parent::__construct(self::ALWAYS, [
            'options' => [
                self::NEVER => $this->translator->trans('never'),
                self::RACE => $this->translator->trans('only for race results'),
                self::ALWAYS => $this->translator->trans('always'),
            ],
        ]);
    }

    public function showNever(): bool
    {
        return $this->value() == self::NEVER;
    }

    /**
     * Show only for races
     */
    public function showRace(): bool
    {
        return $this->value() == self::RACE;
    }

    public function showAlways(): bool
    {
        return $this->value() == self::ALWAYS;
    }
}

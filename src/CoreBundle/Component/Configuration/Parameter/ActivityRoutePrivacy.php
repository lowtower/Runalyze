<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter;

use Runalyze\Parameter\Select;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Activity route privacy
 * @author Hannes Christiansen
 */
class ActivityRoutePrivacy extends Select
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

    public function __construct(TranslatorInterface $translator)
    {
        parent::__construct(self::ALWAYS, [
            'options' => [
                self::NEVER => $translator->trans('never'),
                self::RACE => $translator->trans('only for race results'),
                self::ALWAYS => $translator->trans('always'),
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

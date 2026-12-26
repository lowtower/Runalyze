<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Configuration;

use DateInvalidTimeZoneException;
use DateTimeImmutable;
use DateTimeZone;
use Runalyze\Bundle\CoreBundle\Component\Account\TimezoneIds;

final class TimezoneChoices
{
    /**
     * @return array<int, string> Labels indexed by timezone id.
     */
    public static function at(DateTimeImmutable $instant): array
    {
        $groups = [];
        foreach (TimezoneIds::NAMES as $id => $name) {
            try {
                $local = $instant->setTimezone(new DateTimeZone($name));
            } catch (DateInvalidTimeZoneException) {
                continue;
            }

            $groups[$local->getOffset()][$id] = sprintf(
                '(UTC%s) %s - %s',
                $local->format('P'),
                str_replace('_', '', $name),
                $local->format('g:i A')
            );
        }

        ksort($groups);
        $choices = [];
        foreach ($groups as $labels) {
            $choices += $labels;
        }

        return $choices;
    }
}

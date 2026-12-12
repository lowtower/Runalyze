<?php

declare(strict_types=1);

namespace Runalyze\Dataset\Keys;

use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;

class FlightTime extends AbstractKey
{
    public function id(): int
    {
        return \Runalyze\Dataset\Keys::FLIGHT_TIME;
    }

    public function column(): array
    {
        return ['cadence', 'groundcontact'];
    }

    public function label(): string
    {
        return $this->translator->trans('Flight time');
    }

    public function stringFor(DatasetContext $context): string
    {
        return $context->dataview()
            ->flightTime();
    }

    public function cssClass(): string
    {
        return 'small';
    }
}

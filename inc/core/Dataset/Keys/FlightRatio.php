<?php

declare(strict_types=1);

namespace Runalyze\Dataset\Keys;

use Runalyze\Dataset\Context;

class FlightRatio extends AbstractKey
{
    public function id(): int
    {
        return \Runalyze\Dataset\Keys::FLIGHT_RATIO;
    }

    public function column(): array
    {
        return ['cadence', 'groundcontact'];
    }

    public function label(): string
    {
        return $this->translator->trans('Flight ratio');
    }

    public function stringFor(Context $context): string
    {
        return $context->dataview()
            ->flightRatio();
    }

    public function cssClass(): string
    {
        return 'small';
    }
}

<?php

declare(strict_types=1);

namespace Runalyze\Dataset\Keys;

use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Dataset\Keys;

class RPE extends AbstractKey
{
    public function id(): int
    {
        return Keys::RPE;
    }

    public function column(): string
    {
        return 'rpe';
    }

    public function label(): string
    {
        return $this->translator->trans('RPE');
    }

    public function description(): string
    {
        return $this->translator->trans('Rating of Perceived Exertion or Borg scale, a scale devised to show perceived exertion during exercise');
    }

    public function stringFor(DatasetContext $context): string
    {
        return (string) $context->dataview()->rpe();
    }
}

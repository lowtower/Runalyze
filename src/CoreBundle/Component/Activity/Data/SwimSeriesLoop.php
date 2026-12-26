<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Data;

final class SwimSeriesLoop extends AbstractSeriesLoop
{
    public function __construct(SwimSeries $object)
    {
        parent::__construct($object);
    }

    public function stroke(): int
    {
        return (int) $this->current(SwimSeries::STROKE);
    }

    public function stroketype(): int
    {
        return (int) $this->current(SwimSeries::STROKETYPE);
    }

    public function swolf(): int
    {
        return (int) $this->current(SwimSeries::SWOLF);
    }

    protected function createNewObject(array $data): SwimSeries
    {
        return new SwimSeries($data);
    }
}

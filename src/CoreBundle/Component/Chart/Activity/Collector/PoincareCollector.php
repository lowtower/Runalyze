<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Chart\Activity\Collector;

use Runalyze\Model\HRV\Entity;

final readonly class PoincareCollector
{
    public function __construct(
        private Entity $hrv,
        private int $filter = 200
    ) {}

    /**
     * @return list<array{int|float, int|float}>
     */
    public function pairs(): array
    {
        $data = $this->hrv->data();
        $count = $this->hrv->num();
        $pairs = [];

        for ($i = 1; $i < $count; ++$i) {
            $previous = $data[$i - 1];
            $current = $data[$i];

            if (is_numeric($previous) && is_numeric($current) && abs($previous - $current) < $this->filter) {
                $pairs[] = [$previous + 0, $current + 0];
            }
        }

        return $pairs;
    }
}

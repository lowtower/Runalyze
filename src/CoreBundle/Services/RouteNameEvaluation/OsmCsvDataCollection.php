<?php

namespace Runalyze\Bundle\CoreBundle\Services\RouteNameEvaluation;

use InvalidArgumentException;

/**
 * Represents all result line from a Overpass response.
 * #TSC
 */
class OsmCsvDataCollection
{
    /**
     * @var list<OsmCsvData>
     */
    protected array $data = [];

    /**
     * @var array<array-key, string> Categories indexed by place name.
     */
    protected array $names = [];

    /**
     * Lines without a usable element are skipped, so that they do not prevent the evaluation of the others.
     *
     * @param string $csvLines Overpass lines seperated with |
     */
    public function __construct(string $csvLines)
    {
        $lines = explode(PHP_EOL, $csvLines);

        foreach ($lines as $l) {
            if (substr($l, 0, 6) !== '@type' . OsmCsvData::SEPERATOR && $l !== '') { // ignore header-line
                try {
                    $this->data[] = new OsmCsvData($l);
                } catch (InvalidArgumentException) {
                    continue;
                }
            }
        }

        $this->sort();
        $this->fillOrderedNames();
    }

    protected function sort(): void
    {
        usort($this->data, function ($a, $b): int {
            $r = $a->order <=> $b->order;
            if ($r !== 0) {
                return $r;
            }

            // order is the same, sort with name
            return $a->name <=> $b->name;
        });
    }

    public function hasNames(): bool
    {
        return $this->data !== [];
    }

    /**
     * fills the internal array which map the names to a category.
     */
    protected function fillOrderedNames(): void
    {
        foreach ($this->data as $e) {
            $n = empty($e->nameDe) ? $e->name : $e->nameDe;

            // if this name is not already in the list, add it
            if (! array_key_exists($n, $this->names)) {
                $this->names[$n] = $e->category;
            }
        }
    }

    /**
     * Numeric names can become integer keys in PHP.
     *
     * @return list<int|string>
     */
    public function getNames(string $category): array
    {
        return array_keys(array_filter($this->names, fn ($v, $k): bool => $v == $category, ARRAY_FILTER_USE_BOTH));
    }
}

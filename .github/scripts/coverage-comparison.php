<?php

declare(strict_types=1);

function coverageComparisonFails(
    int $baseCovered,
    int $baseTotal,
    int $headCovered,
    int $headTotal,
): bool {
    $baseUncovered = $baseTotal - $baseCovered;
    $headUncovered = $headTotal - $headCovered;

    if ($headTotal < $baseTotal) {
        return $headUncovered > $baseUncovered;
    }

    return $headCovered * $baseTotal < $baseCovered * $headTotal;
}

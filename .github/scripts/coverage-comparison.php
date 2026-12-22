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

/**
 * @return array{int, int} Covered statements and total statements.
 * @throws RuntimeException
 */
function readCoverage(string $path): array
{
    if (!is_file($path)) {
        throw new RuntimeException("Coverage report not found: $path");
    }

    $xml = simplexml_load_file($path, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    if ($xml === false) {
        throw new RuntimeException("Coverage report is not valid XML: $path");
    }

    if (!isset($xml->project->metrics['statements'], $xml->project->metrics['coveredstatements'])) {
        throw new RuntimeException("Coverage report has no statement metrics: $path");
    }

    $metrics = $xml->project->metrics;
    $total = (int) $metrics['statements'];
    $covered = (int) $metrics['coveredstatements'];

    if ($total <= 0 || $covered < 0 || $covered > $total) {
        throw new RuntimeException("Coverage report contains invalid statement metrics: $path");
    }

    return [$covered, $total];
}

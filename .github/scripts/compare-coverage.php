<?php

declare(strict_types=1);

require_once __DIR__ . '/coverage-comparison.php';

function readCoverage(string $path): array
{
    if (!is_file($path)) {
        fwrite(STDERR, "Coverage report not found: $path\n");
        exit(1);
    }

    $xml = simplexml_load_file($path);
    $metrics = $xml?->project?->metrics;

    if ($metrics === null || !isset($metrics['statements'], $metrics['coveredstatements'])) {
        fwrite(STDERR, "Coverage report has no statement metrics: $path\n");
        exit(1);
    }

    $total = (int) $metrics['statements'];
    $covered = (int) $metrics['coveredstatements'];

    if ($total === 0 || $covered < 0 || $covered > $total) {
        fwrite(STDERR, "Coverage report contains invalid statement metrics: $path\n");
        exit(1);
    }

    return [$covered, $total];
}

[$baseCovered, $baseTotal] = readCoverage((string) getenv('BASELINE_COVERAGE'));
[$headCovered, $headTotal] = readCoverage((string) getenv('PULL_REQUEST_COVERAGE'));

$failed = coverageComparisonFails($baseCovered, $baseTotal, $headCovered, $headTotal);

$basePercentage = 100 * $baseCovered / $baseTotal;
$headPercentage = 100 * $headCovered / $headTotal;
$percentageDelta = $headPercentage - $basePercentage;
$coveredDelta = $headCovered - $baseCovered;
$baseUncovered = $baseTotal - $baseCovered;
$headUncovered = $headTotal - $headCovered;
$uncoveredDelta = $headUncovered - $baseUncovered;

$status = $failed
    ? sprintf('Coverage gate failed: uncovered statements increased by %d', $uncoveredDelta > 0 ? $uncoveredDelta : 0)
    : ($headTotal < $baseTotal
        ? 'Coverage gate passed: code was removed without increasing uncovered statements'
        : 'Coverage gate passed: statement coverage did not decrease');

$report = sprintf(
    "<!-- runalyze-coverage-report -->\n### Code coverage\n\n"
    . "| Revision | Statement coverage | Covered statements | Uncovered statements |\n"
    . "| --- | ---: | ---: | ---: |\n"
    . "| Base branch | %.4f%% | %d/%d | %d |\n"
    . "| Pull request | %.4f%% | %d/%d | %d |\n\n"
    . "**Change:** %+d covered statements (%+.4f pp), %+d uncovered statements  \\n"
    . "**Result:** %s\n\n"
    . "**Gate:** when executable statements are removed, the number of uncovered statements must not increase. Otherwise, statement coverage must not decrease.",
    $basePercentage, $baseCovered, $baseTotal, $baseUncovered,
    $headPercentage, $headCovered, $headTotal, $headUncovered,
    $coveredDelta, $percentageDelta, $uncoveredDelta,
    $status
);

file_put_contents((string) getenv('GITHUB_STEP_SUMMARY'), $report . "\n", FILE_APPEND);

$outputs = "report<<COVERAGE_REPORT\n" . $report . "\nCOVERAGE_REPORT\n"
    . 'failed=' . ($failed ? 'true' : 'false') . "\n";
file_put_contents((string) getenv('GITHUB_OUTPUT'), $outputs, FILE_APPEND);

if ($failed) {
    fwrite(STDERR, sprintf(
        "Coverage gate failed: uncovered statements increased by %d after executable code was removed, or statement coverage decreased without code removal. Coverage changed from %.4f%% to %.4f%%.\n",
        $uncoveredDelta,
        $basePercentage,
        $headPercentage
    ));
} else {
    echo "Coverage gate passed.\n";
}

<?php

declare(strict_types=1);

require_once __DIR__ . '/../../.github/scripts/coverage-comparison.php';

$cases = [
    'removing covered statements is allowed' => [105, 105, 90, 90, false],
    'removing covered statements with unchanged uncovered count is allowed' => [32709, 34693, 32694, 34678, false],
    'adding uncovered statements is rejected' => [90, 100, 90, 101, true],
    'coverage decrease without statement removal is rejected' => [90, 100, 89, 100, true],
    'removing uncovered statements is allowed' => [90, 100, 90, 95, false],
    'removing covered statements and adding uncovered statements is rejected' => [90, 100, 84, 95, true],
    'adding covered statements is allowed' => [90, 100, 91, 101, false],
];

foreach ($cases as $description => [$baseCovered, $baseTotal, $headCovered, $headTotal, $expected]) {
    $actual = coverageComparisonFails($baseCovered, $baseTotal, $headCovered, $headTotal);

    if ($actual !== $expected) {
        throw new RuntimeException(sprintf(
            '%s: expected %s, got %s',
            $description,
            $expected ? 'failure' : 'success',
            $actual ? 'failure' : 'success',
        ));
    }
}

echo sprintf("Coverage comparison tests passed: %d cases.\n", count($cases));

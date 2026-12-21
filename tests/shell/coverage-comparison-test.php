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

$report = tempnam(sys_get_temp_dir(), 'coverage-');
if ($report === false) {
    throw new RuntimeException('Cannot create a temporary coverage report.');
}

try {
    file_put_contents($report, '<coverage><project><metrics statements="10" coveredstatements="7"/></project></coverage>');
    if (readCoverage($report) !== [7, 10]) {
        throw new RuntimeException('Expected covered statements before the total.');
    }

    $invalidReports = [
        '<coverage>' => 'Coverage report is not valid XML',
        '<coverage/>' => 'Coverage report has no statement metrics',
        '<coverage><project/></coverage>' => 'Coverage report has no statement metrics',
        '<coverage><project><metrics statements="0" coveredstatements="0"/></project></coverage>' => 'Coverage report contains invalid statement metrics',
        '<coverage><project><metrics statements="1" coveredstatements="2"/></project></coverage>' => 'Coverage report contains invalid statement metrics',
    ];

    foreach ($invalidReports as $xml => $message) {
        file_put_contents($report, $xml);
        try {
            readCoverage($report);
        } catch (RuntimeException $exception) {
            if ($exception->getMessage() !== $message . ': ' . $report) {
                throw $exception;
            }

            continue;
        }

        throw new RuntimeException('Invalid coverage report was accepted.');
    }
} finally {
    unlink($report);
}

echo sprintf("Coverage comparison tests passed: %d policy cases and %d report cases.\n", count($cases), count($invalidReports) + 1);

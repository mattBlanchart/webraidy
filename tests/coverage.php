
<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$testFile = $argv[1] ?? 'tests/agent-readiness-test.php';
$testPath = realpath($root . '/' . $testFile);

if (!function_exists('xdebug_start_code_coverage')) {
    throw new RuntimeException('Xdebug is not installed.');
}

if (!in_array('coverage', xdebug_info('mode'), true)) {
    throw new RuntimeException('Xdebug coverage mode is not enabled.');
}

if ($testPath === false || !is_file($testPath)) {
    throw new RuntimeException('Test file not found: ' . $testFile);
}

xdebug_start_code_coverage(
    XDEBUG_CC_UNUSED | XDEBUG_CC_DEAD_CODE
);

require $testPath;

$coverage = xdebug_get_code_coverage();

xdebug_stop_code_coverage();

$xml = new DOMDocument('1.0', 'UTF-8');
$xml->formatOutput = true;

$coverageElement = $xml->createElement('coverage');
$coverageElement->setAttribute('version', '1');
$xml->appendChild($coverageElement);

$totalLines = 0;
$coveredLines = 0;

foreach ($coverage as $file => $lines) {

    if (!str_starts_with($file, $root . '/')) {
        continue;
    }

    $relativePath = substr($file, strlen($root) + 1);

    if (
        str_starts_with($relativePath, 'tests/') ||
        str_starts_with($relativePath, 'vendor/') ||
        str_starts_with($relativePath, '.github/')
    ) {
        continue;
    }

    if (!str_ends_with($relativePath, '.php')) {
        continue;
    }

    $fileElement = $xml->createElement('file');
    $fileElement->setAttribute('path', $relativePath);

    ksort($lines);

    foreach ($lines as $lineNumber => $status) {

        // Ignore unreachable code.
        if ($status === -2) {
            continue;
        }

        $covered = $status > 0;

        $lineElement = $xml->createElement('lineToCover');

        $lineElement->setAttribute(
            'lineNumber',
            (string) $lineNumber
        );

        $lineElement->setAttribute(
            'covered',
            $covered ? 'true' : 'false'
        );

        $fileElement->appendChild($lineElement);

        $totalLines++;

        if ($covered) {
            $coveredLines++;
        }
    }

    if ($fileElement->hasChildNodes()) {
        $coverageElement->appendChild($fileElement);
    }
}

if ($totalLines === 0) {
    throw new RuntimeException('No executable source lines collected.');
}

$reportPath = $root . '/coverage.xml';

if ($xml->save($reportPath) === false) {
    throw new RuntimeException('Unable to write coverage report.');
}

echo "Coverage report generated successfully.\n";

printf(
    "Collected line coverage: %.2f%% (%d/%d lines)\n",
    ($coveredLines / $totalLines) * 100,
    $coveredLines,
    $totalLines
);

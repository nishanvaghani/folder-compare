<?php

declare(strict_types=1);

/*
 * Generates the fictional demo folders in test-data/ (MASTER and CUSTOMER).
 *
 *   php bin/generate-demo-data.php            (or: composer demo-data)
 *
 * Every file format the viewer supports is included, with a known difference,
 * so all comparison statuses and viewers can be tried without real customer data.
 * All names, part numbers and companies are made up.
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use App\Demo\DemoDataGenerator;

$target = dirname(__DIR__) . '/test-data';
$summary = (new DemoDataGenerator())->generate($target);

echo "Demo data written to $target\n";
foreach ($summary as $line) {
    echo "  $line\n";
}

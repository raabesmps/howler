<?php

/**
 * A separate PHP process for the concurrency test of the counters: it waits for the agreed instant, then adds to the
 * same counter many times, so every worker hammers the same (day, metric) row at once. Prints "done".
 *
 * Usage: php metrics_worker.php <start-at-unix-microtime> <times>
 */

use App\Services\Metrics;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $startAt, $times] = $argv;
while (microtime(true) < (float) $startAt) {
    usleep(200);
}

for ($i = 0; $i < (int) $times; $i++) {
    Metrics::increment(Metrics::CREATED);
}
echo 'done';

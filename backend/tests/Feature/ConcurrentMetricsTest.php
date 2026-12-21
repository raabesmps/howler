<?php

namespace Tests\Feature;

use App\Services\Metrics;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Tests\Support\RunsWorkers;
use Tests\TestCase;

/** Counters must not lose a count when many requests add to the same row at the same instant (real processes, real PostgreSQL). */
class ConcurrentMetricsTest extends TestCase
{
    use DatabaseTruncation;
    use RunsWorkers;

    private const WORKERS = 8;

    private const TIMES = 25;

    public function test_simultaneous_increments_are_all_counted(): void
    {
        $results = $this->runWorkers('metrics_worker.php', [(string) self::TIMES], self::WORKERS);

        $this->assertSame(array_fill(0, self::WORKERS, 'done'), $results, 'workers said: '.json_encode($results));
        $this->assertSame(self::WORKERS * self::TIMES, (int) DB::table('daily_metrics')->where('metric', Metrics::CREATED)->sum('value'));
        $this->assertSame(1, DB::table('daily_metrics')->where('metric', Metrics::CREATED)->count(), 'still one row for the day');
    }

    /** Committed rows would leak into the next test class. */
    protected function tearDown(): void
    {
        DB::table('daily_metrics')->delete();
        DB::table('idempotency_keys')->delete();

        parent::tearDown();
    }
}

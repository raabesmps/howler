<?php

namespace Tests\Feature;

use App\Models\Howler;
use App\Services\Metrics;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\RunsWorkers;
use Tests\TestCase;

/**
 * The same create request sent by many processes at the same instant, with the same Idempotency-Key: one howler, one voice,
 * and everyone ends up with the same link (real processes, real PostgreSQL, the real HTTP kernel).
 */
class ConcurrentIdempotencyTest extends TestCase
{
    use DatabaseTruncation;
    use RunsWorkers;

    private const WORKERS = 8;

    private string $callsFile;

    protected function setUp(): void
    {
        parent::setUp();
        $this->callsFile = tempnam(sys_get_temp_dir(), 'voice-calls');
    }

    public function test_simultaneous_retries_create_one_howler_and_pay_one_voice(): void
    {
        $results = $this->runWorkers('idempotent_worker.php', [$this->callsFile, '3f1c2b9e-7d4a-4c1e-9a55-0b7d6e2f8a10'], self::WORKERS, [
            'HOWLER_CREATE_PER_MINUTE' => '1000', 'HOWLER_CREATE_PER_DAY' => '1000',
        ]);

        $this->assertCount(1, array_unique($results), 'everyone got the same answer: '.json_encode($results));
        $this->assertStringStartsWith('201:', $results[0]);
        $this->assertSame(1, Howler::query()->count(), 'one howler');
        $calls = array_filter(explode("\n", (string) file_get_contents($this->callsFile)));
        $this->assertCount(1, $calls, 'one paid voice call');
        $this->assertSame(1, (int) DB::table('daily_metrics')->where('metric', Metrics::CREATED)->sum('value'));
        $this->assertSame(self::WORKERS - 1, (int) DB::table('daily_metrics')->where('metric', Metrics::IDEMPOTENT_REPLAY)->sum('value'));
        $this->assertSame(1, DB::table('idempotency_keys')->count());
    }

    /** Committed rows and voice files would leak into the next test class. */
    protected function tearDown(): void
    {
        foreach (DB::table('howlers')->whereNotNull('audio_path')->pluck('audio_path') as $path) {
            Storage::delete($path);
        }
        DB::table('howler_reports')->delete();
        DB::table('howlers')->delete();
        DB::table('daily_metrics')->delete();
        DB::table('idempotency_keys')->delete();
        @unlink($this->callsFile);

        parent::tearDown();
    }
}

<?php

namespace Tests\Feature;

use App\Services\Metrics;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\RunsWorkers;
use Tests\TestCase;

/**
 * The ceiling must hold under a burst: many simultaneous creations, a small limit, a voice generator that counts its calls
 * (real processes, real PostgreSQL). Before #46 every request of the burst read the same count and all of them paid.
 */
class ConcurrentVoiceBudgetTest extends TestCase
{
    use DatabaseTruncation;
    use RunsWorkers;

    private const WORKERS = 10;

    private const LIMIT = 3;

    private string $callsFile;

    protected function setUp(): void
    {
        parent::setUp();
        $this->callsFile = tempnam(sys_get_temp_dir(), 'voice-calls');
    }

    public function test_a_burst_makes_at_most_limit_calls_to_the_voice_and_the_rest_are_born_without_a_voice(): void
    {
        $results = $this->runWorkers('create_worker.php', [$this->callsFile], self::WORKERS, ['HOWLER_VOICE_DAILY_LIMIT' => (string) self::LIMIT]);

        $counts = array_count_values($results);
        $this->assertEquals(['voice' => self::LIMIT, 'novoice' => self::WORKERS - self::LIMIT], $counts, 'workers said: '.json_encode($results));
        $calls = array_filter(explode("\n", (string) file_get_contents($this->callsFile)));
        $this->assertCount(self::LIMIT, $calls, 'the generator was called at most the limit');
        $this->assertSame(self::LIMIT, (int) DB::table('daily_metrics')->where('metric', Metrics::VOICE_ATTEMPTS)->sum('value'));
        $this->assertSame(self::WORKERS, (int) DB::table('daily_metrics')->where('metric', Metrics::CREATED)->sum('value'), 'every howler was created: the budget never fails a creation');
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

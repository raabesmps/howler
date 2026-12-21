<?php

namespace Tests\Feature;

use App\Models\Howler;
use App\Services\Metrics;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Tests\TestCase;

/** ADR-007: aggregate counters, one per event, and nothing that points at a howler or a person. */
class MetricsTest extends TestCase
{
    use RefreshDatabase;

    private function total(string $metric): int
    {
        return (int) DB::table('daily_metrics')->where('metric', $metric)->sum('value');
    }

    private function openAiReplies(): void
    {
        config(['services.openai.key' => 'sk-test']);
        Http::fake(['api.openai.com/*' => Http::response([
            'choices' => [['message' => ['audio' => ['data' => base64_encode('RIFFfake'), 'transcript' => 'Hello there']]]],
            'usage' => ['prompt_tokens' => 120, 'completion_tokens' => 340],
        ])]);
    }

    public function test_creating_counts_one_created_and_one_fallback_when_there_is_no_server_voice(): void
    {
        $this->postJson('/api/howlers', ['message' => 'Hello there'])->assertCreated();

        $this->assertSame(1, $this->total(Metrics::CREATED));
        $this->assertSame(1, $this->total(Metrics::VOICE_FALLBACK));
        $this->assertSame(0, $this->total(Metrics::VOICE_GENERATED));
        $this->assertSame(0, $this->total(Metrics::VOICE_FAILED), 'no voice was attempted, so nothing failed');
    }

    public function test_a_voice_that_works_counts_generated_tokens_and_latency(): void
    {
        Storage::fake();
        $this->openAiReplies();

        $this->postJson('/api/howlers', ['message' => 'Hello there'])->assertCreated()->assertJsonPath('voice', true);

        $this->assertSame(1, $this->total(Metrics::CREATED));
        $this->assertSame(1, $this->total(Metrics::VOICE_GENERATED));
        $this->assertSame(0, $this->total(Metrics::VOICE_FALLBACK));
        $this->assertSame(120, $this->total(Metrics::TOKENS_IN));
        $this->assertSame(340, $this->total(Metrics::TOKENS_OUT));
        $this->assertGreaterThanOrEqual(0, $this->total(Metrics::VOICE_LATENCY_MS));
    }

    public function test_a_voice_that_fails_counts_failed_and_fallback_and_no_tokens(): void
    {
        config(['services.openai.key' => 'sk-test']);
        Http::fake(['api.openai.com/*' => Http::response(['error' => 'down'], 500)]);

        $this->postJson('/api/howlers', ['message' => 'Hello there'])->assertCreated()->assertJsonPath('voice', false);

        $this->assertSame(1, $this->total(Metrics::VOICE_FAILED));
        $this->assertSame(1, $this->total(Metrics::VOICE_FALLBACK));
        $this->assertSame(0, $this->total(Metrics::TOKENS_IN));
    }

    public function test_opening_counts_once_and_a_refused_second_opening_counts_nothing(): void
    {
        ['token' => $token] = Howler::createSealed('Hi');

        $this->postJson("/api/howlers/{$token}/open")->assertOk();
        $this->postJson("/api/howlers/{$token}/open")->assertStatus(410);
        $this->postJson('/api/howlers/'.str_repeat('a', 22).'/open')->assertNotFound();

        $this->assertSame(1, $this->total(Metrics::OPENED));
    }

    public function test_looking_at_a_link_counts_nothing(): void
    {
        ['token' => $token] = Howler::createSealed('Hi');

        $this->getJson("/api/howlers/{$token}")->assertOk();

        $this->assertSame(0, DB::table('daily_metrics')->count());
    }

    public function test_the_purge_counts_the_expired_ones_and_never_touches_the_counters(): void
    {
        Howler::createSealed('late 1', null, null, now()->subMinute());
        Howler::createSealed('late 2', null, null, now()->subMinute());
        Howler::createSealed('on time');
        Metrics::increment(Metrics::CREATED, 7);
        $before = DB::table('daily_metrics')->where('metric', Metrics::CREATED)->value('value');

        $this->artisan('howlers:purge')->assertSuccessful();

        $this->assertSame(2, $this->total(Metrics::EXPIRED));
        $this->assertSame((int) $before, $this->total(Metrics::CREATED));

        // old tombstones are deleted, the history of the product is not
        DB::table('daily_metrics')->insert(['day' => now()->subDays(400)->toDateString(), 'metric' => Metrics::OPENED, 'value' => 5]);
        $this->artisan('howlers:purge')->assertSuccessful();
        $this->assertSame(5, $this->total(Metrics::OPENED));
    }

    public function test_a_report_counts_once(): void
    {
        ['token' => $token] = Howler::createSealed('Hi');

        $this->postJson("/api/howlers/{$token}/report", ['reason' => 'abuse'])->assertCreated();

        $this->assertSame(1, $this->total(Metrics::REPORTED));
    }

    public function test_the_table_cannot_describe_a_single_howler(): void
    {
        $this->assertEqualsCanonicalizing(['day', 'metric', 'value'], Schema::getColumnListing('daily_metrics'));

        // a second event of the same kind on the same day adds to the row: there is no row per howler
        $this->postJson('/api/howlers', ['message' => 'One'])->assertCreated();
        $this->postJson('/api/howlers', ['message' => 'Two'])->assertCreated();
        $this->assertSame(1, DB::table('daily_metrics')->where('metric', Metrics::CREATED)->count());
        $this->assertSame(2, $this->total(Metrics::CREATED));
    }

    public function test_an_unknown_metric_is_a_programming_mistake(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Metrics::increment('visitor_ip');
    }

    public function test_recording_nothing_or_zero_writes_nothing(): void
    {
        Metrics::record([]);
        Metrics::record([Metrics::CREATED => 0]);

        $this->assertSame(0, DB::table('daily_metrics')->count());
    }

    public function test_a_metrics_failure_never_breaks_the_product(): void
    {
        Schema::drop('daily_metrics');

        $this->postJson('/api/howlers', ['message' => 'Still works'])->assertCreated();
    }
}

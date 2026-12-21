<?php

namespace Tests\Feature;

use App\Services\Metrics;
use App\Services\VoiceBudget;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\ConnectTimeoutException;
use GuzzleHttp\Exception\NetworkTimeoutException;
use GuzzleHttp\Psr7\Request;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** The daily ceiling counts attempts, reserves before the call, and gives one back only when nothing could have been charged (#46). */
class VoiceBudgetTest extends TestCase
{
    use RefreshDatabase;

    private function attempts(): int
    {
        return (int) DB::table('daily_metrics')->where('metric', Metrics::VOICE_ATTEMPTS)->sum('value');
    }

    private function withKey(int $limit = 300): void
    {
        config(['services.openai.key' => 'sk-test', 'howler.voice_daily_limit' => $limit]);
    }

    private function create(string $message = 'Hi'): TestResponse
    {
        return $this->postJson('/api/howlers', ['message' => $message])->assertCreated();
    }

    private function failsWith(\Throwable $previous): void
    {
        Http::fake(fn () => throw new ConnectionException('boom', 0, $previous));
    }

    public function test_reservations_stop_exactly_at_the_limit(): void
    {
        config(['howler.voice_daily_limit' => 2]);
        $budget = new VoiceBudget;

        $today = now()->toDateString();
        $this->assertSame($today, $budget->reserve());
        $this->assertSame($today, $budget->reserve());
        $this->assertNull($budget->reserve());
        $this->assertNull($budget->reserve());
        $this->assertSame(2, $this->attempts(), 'refused reservations do not count');
    }

    public function test_a_limit_of_zero_means_no_voices(): void
    {
        config(['howler.voice_daily_limit' => 0]);

        $this->assertNull((new VoiceBudget)->reserve());
        $this->assertSame(0, DB::table('daily_metrics')->count());
    }

    public function test_the_budget_is_per_day(): void
    {
        config(['howler.voice_daily_limit' => 1]);
        DB::table('daily_metrics')->insert(['day' => now()->subDay()->toDateString(), 'metric' => Metrics::VOICE_ATTEMPTS, 'value' => 1]);

        $this->assertNotNull((new VoiceBudget)->reserve(), 'yesterday is full, today is empty');
    }

    public function test_release_gives_one_back_and_never_goes_below_zero(): void
    {
        config(['howler.voice_daily_limit' => 5]);
        $budget = new VoiceBudget;
        $day = $budget->reserve();
        $budget->release($day);
        $budget->release($day);

        $this->assertSame(0, $this->attempts());
    }

    public function test_a_release_after_midnight_goes_back_to_the_day_it_was_taken_from(): void
    {
        config(['howler.voice_daily_limit' => 5]);
        $this->travelTo(now()->setTime(23, 59, 50));
        $budget = new VoiceBudget;
        $yesterday = $budget->reserve();
        $budget->reserve();

        $this->travelTo(now()->addMinute()); // it is a new UTC day now
        $today = $budget->reserve();
        $budget->release($yesterday);

        $perDay = DB::table('daily_metrics')->where('metric', Metrics::VOICE_ATTEMPTS)->pluck('value', 'day')->mapWithKeys(fn ($v, $d) => [substr((string) $d, 0, 10) => (int) $v])->all();
        $this->assertSame(1, $perDay[$yesterday], 'yesterday got its call back');
        $this->assertSame(1, $perDay[$today], 'today was not decremented');
        $this->assertNotSame($yesterday, $today);
    }

    public function test_at_the_ceiling_the_howler_is_still_created_without_calling_the_provider(): void
    {
        Storage::fake();
        $this->withKey(1);
        Http::fake(['api.openai.com/*' => Http::response(['choices' => [['message' => ['audio' => ['data' => base64_encode('RIFFfake'), 'transcript' => 'One']]]], 'usage' => []])]);

        $this->create('One')->assertJsonPath('voice', true);
        $this->create('Two')->assertJsonPath('voice', false);
        $this->create('Three')->assertJsonPath('voice', false);

        Http::assertSentCount(1);
        $this->assertSame(1, $this->attempts());
        $this->assertSame(2, (int) DB::table('daily_metrics')->where('metric', Metrics::VOICE_FALLBACK)->sum('value'));
        $this->assertSame(0, (int) DB::table('daily_metrics')->where('metric', Metrics::VOICE_FAILED)->sum('value'), 'refused by the ceiling is not a failed voice');
    }

    public function test_a_retry_is_a_second_reservation_so_a_wrong_transcript_cannot_double_the_ceiling(): void
    {
        $this->withKey(1);
        $wrong = ['choices' => [['message' => ['audio' => ['data' => base64_encode('RIFFfake'), 'transcript' => 'I am sorry, I cannot help with that.']]]], 'usage' => ['prompt_tokens' => 100, 'completion_tokens' => 300]];
        Http::fake(['api.openai.com/*' => Http::response($wrong)]);

        $this->create('Hello there my friend')->assertJsonPath('voice', false);

        Http::assertSentCount(1); // the second try was refused by the ceiling: no retry
        $this->assertSame(1, $this->attempts());
        $this->assertSame(1, (int) DB::table('daily_metrics')->where('metric', Metrics::VOICE_FAILED)->sum('value'));
    }

    public function test_with_room_for_two_a_wrong_transcript_is_retried_once_and_both_calls_count(): void
    {
        $this->withKey(2);
        $wrong = ['choices' => [['message' => ['audio' => ['data' => base64_encode('RIFFfake'), 'transcript' => 'I am sorry, I cannot help with that.']]]], 'usage' => []];
        Http::fake(['api.openai.com/*' => Http::response($wrong)]);

        $this->create('Hello there my friend')->assertJsonPath('voice', false);
        $this->create('Hello there my friend')->assertJsonPath('voice', false);

        Http::assertSentCount(2);
        $this->assertSame(2, $this->attempts());
    }

    public function test_a_call_that_was_charged_and_then_failed_still_counts(): void
    {
        Storage::fake();
        $this->withKey(10);
        // the provider answers (and charges) but the words are not the line: the voice is thrown away
        Http::fake(['api.openai.com/*' => Http::response(['choices' => [['message' => ['audio' => ['data' => base64_encode('RIFFfake'), 'transcript' => 'I am sorry, I cannot help with that.']]]], 'usage' => ['prompt_tokens' => 100, 'completion_tokens' => 300]])]);

        $this->create('Hello there my friend')->assertJsonPath('voice', false);

        $this->assertSame(2, $this->attempts(), 'the retry is a second reservation');
        $this->assertSame(1, (int) DB::table('daily_metrics')->where('metric', Metrics::VOICE_FAILED)->sum('value'));
    }

    public function test_an_upstream_error_counts_because_we_cannot_prove_it_was_free(): void
    {
        $this->withKey(10);
        Http::fake(['api.openai.com/*' => Http::response(['error' => 'down'], 500)]);

        $this->create()->assertJsonPath('voice', false);

        $this->assertSame(2, $this->attempts(), 'two tries, two reservations');
    }

    public function test_a_request_that_never_left_gives_the_attempt_back(): void
    {
        $request = new Request('POST', '/');
        foreach ([new ConnectException('could not connect', $request), new ConnectTimeoutException('connect timed out', $request)] as $failure) {
            $this->withKey(10);
            $this->failsWith($failure);

            $this->create()->assertJsonPath('voice', false);
        }

        $this->assertSame(0, $this->attempts(), 'the connection was never established: nothing reached the provider');
        $this->assertSame(2, (int) DB::table('daily_metrics')->where('metric', Metrics::VOICE_FAILED)->sum('value'), 'but each howler still shows as a failed voice');
    }

    public function test_a_timeout_keeps_the_attempt_because_the_call_may_have_been_processed(): void
    {
        $this->withKey(10);
        $this->failsWith(new NetworkTimeoutException('timed out waiting for the answer', new Request('POST', '/')));

        $this->create()->assertJsonPath('voice', false);

        $this->assertSame(2, $this->attempts(), 'both tries may have been processed');
    }

    public function test_when_the_budget_cannot_be_read_the_howler_is_created_without_a_voice(): void
    {
        $this->withKey(10);
        Http::fake();
        Schema::drop('daily_metrics');

        $this->create()->assertJsonPath('voice', false);

        Http::assertNothingSent();
    }
}

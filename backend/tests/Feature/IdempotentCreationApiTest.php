<?php

namespace Tests\Feature;

use App\Actions\CreateHowler;
use App\Models\Howler;
use App\Services\IdempotencyVault;
use App\Services\IdempotentCreation;
use App\Services\Metrics;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\TestCase;

/** ADR-009: a retry of the same attempt gets the same link and creates and pays nothing twice. */
class IdempotentCreationApiTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = '3f1c2b9e-7d4a-4c1e-9a55-0b7d6e2f8a10';

    private function create(array $body = ['message' => 'Clean your room', 'recipient_name' => 'Ana'], ?string $key = self::KEY): TestResponse
    {
        return $this->postJson('/api/howlers', $body, $key === null ? [] : ['Idempotency-Key' => $key]);
    }

    private function voiceReplies(): void
    {
        Storage::fake();
        config(['services.openai.key' => 'sk-test']);
        Http::fake(['api.openai.com/*' => Http::response([
            'choices' => [['message' => ['audio' => ['data' => base64_encode('RIFFfake'), 'transcript' => 'Clean your room']]]],
            'usage' => ['prompt_tokens' => 100, 'completion_tokens' => 300],
        ])]);
    }

    public function test_a_retry_gets_the_same_link_one_howler_and_one_voice(): void
    {
        $this->voiceReplies();

        $first = $this->create()->assertCreated();
        $second = $this->create()->assertCreated()->assertHeader('Idempotent-Replayed', 'true');

        $this->assertSame($first->json('token'), $second->json('token'));
        $this->assertSame($first->json(), $second->json());
        $this->assertSame(1, Howler::query()->count());
        Http::assertSentCount(1);
        $this->assertSame(1, (int) DB::table('daily_metrics')->where('metric', Metrics::CREATED)->sum('value'));
        $this->assertSame(1, (int) DB::table('daily_metrics')->where('metric', Metrics::IDEMPOTENT_REPLAY)->sum('value'));
        $this->assertNull($first->headers->get('Idempotent-Replayed'));
    }

    public function test_the_same_key_with_another_message_or_name_is_refused_and_creates_nothing(): void
    {
        $this->create()->assertCreated();

        $this->create(['message' => 'Something else', 'recipient_name' => 'Ana'])->assertStatus(409)->assertJsonPath('code', 'idempotency_conflict');
        $this->create(['message' => 'Clean your room', 'recipient_name' => 'Bia'])->assertStatus(409);
        $this->create(['message' => 'Clean your room'])->assertStatus(409);

        $this->assertSame(1, Howler::query()->count());
    }

    public function test_another_key_is_another_howler(): void
    {
        $this->create()->assertCreated();
        $this->create(key: 'a-different-key-0123456789')->assertCreated();

        $this->assertSame(2, Howler::query()->count());
    }

    public function test_without_the_header_nothing_changes(): void
    {
        $a = $this->create(key: null)->assertCreated();
        $b = $this->create(key: null)->assertCreated();

        $this->assertNotSame($a->json('token'), $b->json('token'));
        $this->assertSame(0, DB::table('idempotency_keys')->count());
    }

    public function test_a_malformed_key_is_refused(): void
    {
        foreach (['short', str_repeat('a', 81), 'has spaces in it 0123456789', 'emoji-0123456789-🔥🔥🔥'] as $bad) {
            $this->create(key: $bad)->assertStatus(422)->assertJsonPath('errors.idempotency_key.0', 'invalid');
        }
        $this->assertSame(0, Howler::query()->count());
    }

    public function test_an_invalid_body_is_refused_before_anything_is_remembered(): void
    {
        $this->create(['message' => ''])->assertStatus(422);

        $this->assertSame(0, DB::table('idempotency_keys')->count());
    }

    public function test_what_is_stored_cannot_be_read_without_the_key(): void
    {
        $token = $this->create()->json('token');

        $row = DB::table('idempotency_keys')->first();
        $this->assertSame(IdempotencyVault::lookupHash(self::KEY), $row->key_hash);
        $this->assertStringNotContainsString(self::KEY, json_encode($row));
        $this->assertStringNotContainsString($token, json_encode($row), 'the token is not in the row');
        $this->assertStringNotContainsString($token, base64_decode($row->response));
        $this->assertStringNotContainsString('Ana', json_encode($row), 'neither is the name');
        $this->assertSame($token, IdempotencyVault::open(self::KEY, $row->response)['token'], 'with the key it opens');
        $this->assertNull(IdempotencyVault::open('not-the-key-0123456789', $row->response));
    }

    public function test_the_table_has_no_link_to_the_howler(): void
    {
        $this->assertEqualsCanonicalizing(['key_hash', 'payload_hash', 'response', 'created_at', 'expires_at'], Schema::getColumnListing('idempotency_keys'));
    }

    public function test_after_the_window_the_key_is_forgotten_and_the_purge_deletes_the_row(): void
    {
        $first = $this->create()->assertCreated()->json('token');

        $this->travel(IdempotentCreation::WINDOW_MINUTES + 1)->minutes();

        // an expired row is never replayed, even before the purge has run
        $again = $this->create()->assertCreated();
        $this->assertNotSame($first, $again->json('token'));
        $this->assertNull($again->headers->get('Idempotent-Replayed'));

        $this->travel(IdempotentCreation::WINDOW_MINUTES + 1)->minutes();
        $this->artisan('howlers:purge')->assertSuccessful();
        $this->assertSame(0, DB::table('idempotency_keys')->count(), 'gone from the database');
    }

    public function test_a_failed_creation_releases_the_key_so_the_retry_can_run(): void
    {
        $this->mock(CreateHowler::class, fn ($mock) => $mock->shouldReceive('__invoke')->once()->andThrow(new RuntimeException('boom')));
        $this->postJson('/api/howlers', ['message' => 'Hi'], ['Idempotency-Key' => self::KEY])->assertStatus(500);
        $this->assertSame(0, DB::table('idempotency_keys')->count(), 'the claim is gone');

        $this->app->forgetInstance(CreateHowler::class);
        $this->postJson('/api/howlers', ['message' => 'Hi'], ['Idempotency-Key' => self::KEY])->assertCreated();
    }

    public function test_a_request_that_is_still_creating_answers_in_progress_and_a_dead_one_is_taken_over(): void
    {
        // another request claimed the key a moment ago and has not stored its answer
        DB::table('idempotency_keys')->insert([
            'key_hash' => IdempotencyVault::lookupHash(self::KEY),
            'payload_hash' => IdempotencyVault::payloadHash(self::KEY, 'Clean your room', 'Ana'),
            'created_at' => now(), 'expires_at' => now()->addMinutes(10),
        ]);

        $this->create()->assertStatus(409)->assertJsonPath('code', 'idempotency_in_progress')->assertHeader('Retry-After', '2');
        $this->assertSame(0, Howler::query()->count());

        // two minutes later its request is presumed dead: this one takes the claim over
        $this->travel(IdempotentCreation::STALE_AFTER_SECONDS + 5)->seconds();
        $this->create()->assertCreated();
        $this->assertSame(1, Howler::query()->count());
    }
}

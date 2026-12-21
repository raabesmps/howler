<?php

namespace Tests\Feature;

use App\Models\Howler;
use App\Services\IdempotencyVault;
use App\Services\IdempotentCreation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Asking again about an attempt that was already counted must not spend the creation quota, or a slow voice turns the
 * browser's polling into a 429 and the person never gets the link (ADR-009). A new or rotated key must still count.
 * These tests run with the product's real limits (5 a minute, 40 a day), not the raised ones of the other tests.
 */
class IdempotentRateLimitTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = '3f1c2b9e-7d4a-4c1e-9a55-0b7d6e2f8a10';

    protected function setUp(): void
    {
        parent::setUp();
        config(['howler.limits.create_per_minute' => 5, 'howler.limits.create_per_day' => 40, 'howler.limits.replay_per_minute' => 120]);
    }

    private function create(string $key, string $message = 'Clean your room'): TestResponse
    {
        return $this->postJson('/api/howlers', ['message' => $message, 'recipient_name' => 'Ana'], ['Idempotency-Key' => $key]);
    }

    public function test_replays_do_not_use_the_creation_quota_but_a_rotated_key_does(): void
    {
        $this->create(self::KEY)->assertCreated();
        for ($i = 0; $i < 30; $i++) {
            $this->create(self::KEY)->assertCreated()->assertHeader('Idempotent-Replayed', 'true');
        }

        // 30 replays used none of the 5 a minute: four more new howlers fit (one is already counted)...
        for ($i = 0; $i < 4; $i++) {
            $this->create('another-key-number-'.$i.'-padding')->assertCreated();
        }
        // ...and a sixth new key is refused: rotating the key is not a way around the limit
        $this->create('one-key-too-many-0123456789')->assertStatus(429);
        $this->assertSame(5, Howler::query()->count());
    }

    public function test_asking_again_while_it_is_still_creating_never_gets_a_429(): void
    {
        DB::table('idempotency_keys')->insert([
            'key_hash' => IdempotencyVault::lookupHash(self::KEY),
            'payload_hash' => IdempotencyVault::payloadHash(self::KEY, 'Clean your room', 'Ana'),
            'created_at' => now(), 'expires_at' => now()->addMinutes(10),
        ]);

        for ($i = 0; $i < 40; $i++) {
            $this->create(self::KEY)->assertStatus(409)->assertJsonPath('code', 'idempotency_in_progress');
        }

        $this->create('a-brand-new-key-0123456789')->assertCreated(); // the creation quota is untouched
    }

    public function test_retries_have_their_own_ceiling(): void
    {
        config(['howler.limits.replay_per_minute' => 3]);
        $this->create(self::KEY)->assertCreated();

        for ($i = 0; $i < 3; $i++) {
            $this->create(self::KEY)->assertCreated();
        }
        $this->create(self::KEY)->assertStatus(429);
    }

    public function test_a_reused_key_with_another_payload_is_not_a_retry_and_counts(): void
    {
        $this->create(self::KEY)->assertCreated(); // 1 of 5

        for ($i = 0; $i < 4; $i++) {
            $this->create(self::KEY, 'Something else '.$i)->assertStatus(409)->assertJsonPath('code', 'idempotency_conflict'); // 2 to 5
        }
        $this->create(self::KEY, 'Something else again')->assertStatus(429);
    }

    public function test_an_expired_key_and_a_dead_claim_are_new_creations_and_count(): void
    {
        $payload = IdempotencyVault::payloadHash(self::KEY, 'Clean your room', 'Ana');
        DB::table('idempotency_keys')->insert([
            'key_hash' => IdempotencyVault::lookupHash(self::KEY), 'payload_hash' => $payload,
            'response' => IdempotencyVault::seal(self::KEY, ['token' => 'x']),
            'created_at' => now()->subMinutes(20), 'expires_at' => now()->subMinutes(10),
        ]);
        $this->assertFalse(app(IdempotentCreation::class)->isRetryOfKnownAttempt(self::KEY, $payload), 'expired');

        DB::table('idempotency_keys')->update(['response' => null, 'created_at' => now()->subSeconds(IdempotentCreation::STALE_AFTER_SECONDS + 5), 'expires_at' => now()->addMinutes(5)]);
        $this->assertFalse(app(IdempotentCreation::class)->isRetryOfKnownAttempt(self::KEY, $payload), 'a dead claim would create again');

        DB::table('idempotency_keys')->update(['created_at' => now()]);
        $this->assertTrue(app(IdempotentCreation::class)->isRetryOfKnownAttempt(self::KEY, $payload), 'a live claim is a retry');
    }

    public function test_a_request_without_a_key_counts_as_before(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/howlers', ['message' => 'Hi'])->assertCreated();
        }
        $this->postJson('/api/howlers', ['message' => 'Hi'])->assertStatus(429);
    }
}

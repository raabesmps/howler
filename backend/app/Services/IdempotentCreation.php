<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Runs a creation at most once per Idempotency-Key (ADR-009).
 *
 * The first request CLAIMS the key with an insert; whoever loses the race for the same key finds the claim. Then:
 *  - the claim has its answer stored: replay it (same token, no new howler, no new voice);
 *  - the claim has no answer yet: another request is creating right now, so say "in progress" and let the client retry
 *    (no PHP worker is held waiting); a claim older than STALE_AFTER_SECONDS belonged to a request that died and is taken over;
 *  - the payload differs from the one that claimed the key: a conflict, nothing is created.
 * A creation that throws releases its claim so the retry can run.
 */
class IdempotentCreation
{
    public const OUTCOME_CREATED = 'created';

    public const OUTCOME_REPLAYED = 'replayed';

    public const OUTCOME_CONFLICT = 'conflict';

    public const OUTCOME_IN_PROGRESS = 'in_progress';

    /** How long a key is remembered: long enough for a retry after a dropped connection, short enough to be forgotten. */
    public const WINDOW_MINUTES = 10;

    /** A creation takes at most two voice calls of 30 seconds; past this a claim without an answer is a dead request. */
    public const STALE_AFTER_SECONDS = 120;

    /**
     * Whether this key and payload belong to an attempt that is already counted: a stored answer, or a claim still being
     * served. Such a request is a retry (a replay, or "ask again"), not a new creation, so it does not use the creation
     * limits (ADR-009). A new or rotated key, a different payload, an expired row and a dead claim (which would create
     * again, and pay again) are all new creations: they count.
     */
    public function isRetryOfKnownAttempt(string $key, string $payloadHash): bool
    {
        $now = CarbonImmutable::now();
        $row = DB::table('idempotency_keys')->where('key_hash', IdempotencyVault::lookupHash($key))->first();

        return $row !== null
            && CarbonImmutable::parse($row->expires_at)->gt($now)
            && hash_equals($row->payload_hash, $payloadHash)
            && ($row->response !== null || CarbonImmutable::parse($row->created_at)->gt($now->subSeconds(self::STALE_AFTER_SECONDS)));
    }

    /**
     * @param  Closure(): array<string, mixed>  $create  makes the howler and returns the answer to remember
     * @return array{outcome: string, body: array<string, mixed>|null}
     */
    public function run(string $key, string $payloadHash, Closure $create): array
    {
        $lookup = IdempotencyVault::lookupHash($key);

        for ($pass = 0; $pass < 3; $pass++) {
            $now = CarbonImmutable::now();

            $claimed = DB::affectingStatement(
                'INSERT INTO idempotency_keys (key_hash, payload_hash, created_at, expires_at) VALUES (?, ?, ?, ?) ON CONFLICT (key_hash) DO NOTHING',
                [$lookup, $payloadHash, $now, $now->addMinutes(self::WINDOW_MINUTES)],
            ) === 1;

            if (! $claimed) {
                $row = DB::table('idempotency_keys')->where('key_hash', $lookup)->first();
                if ($row === null) {
                    continue; // deleted between the insert and the read: try the claim again
                }
                if (CarbonImmutable::parse($row->expires_at)->lte($now)) {
                    DB::table('idempotency_keys')->where('key_hash', $lookup)->where('expires_at', '<=', $now)->delete();

                    continue; // an expired key is a key that was never seen
                }
                if (! hash_equals($row->payload_hash, $payloadHash)) {
                    return ['outcome' => self::OUTCOME_CONFLICT, 'body' => null];
                }
                if ($row->response !== null) {
                    $body = IdempotencyVault::open($key, $row->response);

                    return $body === null
                        ? ['outcome' => self::OUTCOME_CONFLICT, 'body' => null]
                        : ['outcome' => self::OUTCOME_REPLAYED, 'body' => $body];
                }
                if (! $this->takeOverIfStale($lookup, $row->created_at, $now)) {
                    return ['outcome' => self::OUTCOME_IN_PROGRESS, 'body' => null];
                }
            }

            return ['outcome' => self::OUTCOME_CREATED, 'body' => $this->createAndRemember($key, $lookup, $create)];
        }

        return ['outcome' => self::OUTCOME_IN_PROGRESS, 'body' => null];
    }

    /** Compare-and-swap on the claim's timestamp: of several requests finding the same dead claim, exactly one takes it. */
    private function takeOverIfStale(string $lookup, string $createdAt, CarbonImmutable $now): bool
    {
        if (CarbonImmutable::parse($createdAt)->gt($now->subSeconds(self::STALE_AFTER_SECONDS))) {
            return false;
        }

        return DB::table('idempotency_keys')
            ->where('key_hash', $lookup)->whereNull('response')->where('created_at', $createdAt)
            ->update(['created_at' => $now]) === 1;
    }

    /**
     * @param  Closure(): array<string, mixed>  $create
     * @return array<string, mixed>
     */
    private function createAndRemember(string $key, string $lookup, Closure $create): array
    {
        try {
            $body = $create();
        } catch (Throwable $e) {
            DB::table('idempotency_keys')->where('key_hash', $lookup)->whereNull('response')->delete(); // let the retry run
            throw $e;
        }

        try {
            DB::table('idempotency_keys')->where('key_hash', $lookup)->update(['response' => IdempotencyVault::seal($key, $body)]);
        } catch (Throwable $e) {
            // The howler exists and the person gets the answer now; only a replay is lost. Log the type, never the answer.
            Log::warning('howler idempotent answer could not be stored', ['reason' => $e::class]);
        }

        return $body;
    }
}

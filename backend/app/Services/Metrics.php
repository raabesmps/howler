<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

/**
 * Daily aggregate counters (ADR-007): the only thing the product measures about itself. A counter is a (day, metric,
 * value) row and never carries a howler, a token, an address or a person.
 *
 * Increments are a single atomic upsert (INSERT ... ON CONFLICT DO UPDATE SET value = value + n), so simultaneous requests
 * never lose a count. Measuring must never break the product: a failure is logged (only its type) and swallowed.
 */
class Metrics
{
    /** A howler was created. */
    public const CREATED = 'created';

    /** A howler was opened (and burned). */
    public const OPENED = 'opened';

    /** A sealed howler passed its expiry and was expired by the purge. */
    public const EXPIRED = 'expired';

    /** The server voice was made and stored. */
    public const VOICE_GENERATED = 'voice_generated';

    /** A howler was created without a server voice, for any reason: the browser reads it. It includes voice_failed. */
    public const VOICE_FALLBACK = 'voice_fallback';

    /** The voice was attempted and did not work (upstream error, wrong words, storage). */
    public const VOICE_FAILED = 'voice_failed';

    /** A howler was reported. */
    public const REPORTED = 'reported';

    /** Sum of the input tokens of the voice calls that worked. */
    public const TOKENS_IN = 'tokens_in';

    /** Sum of the output tokens of the voice calls that worked. */
    public const TOKENS_OUT = 'tokens_out';

    /** Sum of the milliseconds the voice calls that worked took. */
    public const VOICE_LATENCY_MS = 'voice_latency_ms';

    /** A creation retried with the same Idempotency-Key got the stored answer back: no new howler, no new voice (ADR-009). */
    public const IDEMPOTENT_REPLAY = 'idempotent_replay';

    /** Voice generations started today: the daily cost ceiling counts here (VoiceBudget). Attempts, not successes. */
    public const VOICE_ATTEMPTS = 'voice_attempts';

    public const ALL = [
        self::CREATED, self::OPENED, self::EXPIRED, self::VOICE_GENERATED, self::VOICE_FALLBACK,
        self::VOICE_FAILED, self::REPORTED, self::TOKENS_IN, self::TOKENS_OUT, self::VOICE_LATENCY_MS, self::VOICE_ATTEMPTS, self::IDEMPOTENT_REPLAY,
    ];

    public static function increment(string $metric, int $by = 1): void
    {
        self::record([$metric => $by]);
    }

    /**
     * Adds several counters of the same day in one round trip.
     *
     * @param  array<string, int>  $deltas  metric => amount; zero and negative amounts are ignored
     *
     * @throws InvalidArgumentException for a metric that is not in ALL (a programming mistake, caught by the tests)
     */
    public static function record(array $deltas): void
    {
        $rows = [];
        foreach ($deltas as $metric => $by) {
            if (! in_array($metric, self::ALL, true)) {
                throw new InvalidArgumentException("unknown metric {$metric}");
            }
            if ($by > 0) {
                $rows[$metric] = $by;
            }
        }
        if ($rows === []) {
            return;
        }

        $day = now()->toDateString();
        $placeholders = implode(', ', array_fill(0, count($rows), '(?, ?, ?)'));
        $bindings = [];
        foreach ($rows as $metric => $by) {
            array_push($bindings, $day, $metric, $by);
        }

        try {
            DB::statement(
                "INSERT INTO daily_metrics (day, metric, value) VALUES {$placeholders} ON CONFLICT (day, metric) DO UPDATE SET value = daily_metrics.value + EXCLUDED.value",
                $bindings,
            );
        } catch (Throwable $e) {
            Log::warning('howler metrics could not be recorded', ['reason' => $e::class]);
        }
    }
}

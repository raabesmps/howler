<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The daily ceiling on voice generations, the safety net for the OpenAI bill on top of the per-IP limits.
 *
 * It counts ATTEMPTS, not successes, and it reserves one before the call. The reservation is a single statement,
 * INSERT ... ON CONFLICT DO UPDATE ... WHERE value < limit RETURNING: PostgreSQL serialises simultaneous requests on the
 * row, so however many arrive together, at most `limit` of them get a reservation. Counting successes after the fact (the
 * first version) let every request of a burst read the same number and pass, and ignored a call that was charged and then
 * failed (the words did not match, storage failed).
 *
 * A reservation is given back only when the request provably never reached the provider (see VoiceGenerator::reachedProvider);
 * in any doubt it stays counted, because the ceiling exists to protect the bill. When the budget itself cannot be read the
 * answer is "no voice": the howler is still created and the browser reads it. Creating never fails because of the budget.
 *
 * The counter is the `voice_attempts` row of daily_metrics (ADR-007), so it is also what the stats show.
 */
class VoiceBudget
{
    /** Takes one attempt of today's budget. False when the ceiling is reached (or cannot be checked): make no voice. */
    public function reserve(): bool
    {
        $limit = (int) config('howler.voice_daily_limit');
        if ($limit <= 0) {
            return false;
        }

        try {
            $row = DB::selectOne(
                'INSERT INTO daily_metrics (day, metric, value) VALUES (?, ?, 1)
                 ON CONFLICT (day, metric) DO UPDATE SET value = daily_metrics.value + 1 WHERE daily_metrics.value < ?
                 RETURNING value',
                [now()->toDateString(), Metrics::VOICE_ATTEMPTS, $limit],
            );
        } catch (Throwable $e) {
            Log::warning('howler voice budget could not be checked', ['reason' => $e::class]);

            return false;
        }

        return $row !== null; // no row back: the WHERE refused the update, the ceiling is reached
    }

    /** Gives back an attempt that provably consumed nothing. Never goes below zero. */
    public function release(): void
    {
        try {
            DB::update('UPDATE daily_metrics SET value = value - 1 WHERE day = ? AND metric = ? AND value > 0', [now()->toDateString(), Metrics::VOICE_ATTEMPTS]);
        } catch (Throwable $e) {
            Log::warning('howler voice budget could not release an attempt', ['reason' => $e::class]);
        }
    }
}

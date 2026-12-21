# ADR-008: The daily voice ceiling counts attempts and reserves them first

[English](ADR-008-voice-budget.md) · [Português](../pt-BR/decisions/ADR-008-voice-budget.md)

Status: accepted (2026-12-21)
Date: 2026-12-21

## Context

Each howler can cost a voice generation, so ADR-002 added a daily ceiling for everybody (`HOWLER_VOICE_DAILY_LIMIT`) on top of the per-IP limits. The first version counted the howlers that already had a voice and then generated. That has two holes, and both open exactly when the ceiling matters (a burst, an attack):

1. **A race.** Simultaneous creations all read the same count, all pass, and all pay.
2. **A call that costs and does not count.** A generation that is charged and then fails (the words did not match, storage failed) leaves no voice behind, so it was never counted.
3. **A howler is not a call.** Making a voice may call the provider twice (a retry when the words do not match), and each call is charged. Even a ceiling that reserved once per howler would allow up to twice its number in calls on a bad day.

## Decision

- **Reserve a call before every HTTP call to the provider**, not once per howler: each pass of the retry loop in `VoiceGenerator::generate()` asks first, with one statement: `INSERT ... ON CONFLICT (day, metric) DO UPDATE SET value = value + 1 WHERE value < limit RETURNING value`. PostgreSQL serialises simultaneous requests on that row, so at most `limit` of them get a reservation, however many arrive together. No row back means the ceiling is reached: that call is not made, there is no retry, and the howler is born without a server voice.
- **Count calls, not howlers and not successes.** The counter is the `voice_attempts` row of `daily_metrics` (ADR-007), so it is also visible in `howler:stats`.
- **Give a call back only when nothing could have been charged**, on the day it was reserved (a release after midnight UTC does not touch the new day): every try failed before the connection was established (could not resolve the host, refused, TLS handshake, connect timeout). Anything else stays counted: an answer of any status, a timeout after the connection is up, a dropped connection, a transcript that did not match, a storage failure. The ceiling exists to protect the bill, so in doubt the attempt stays.
- **The behaviour at the ceiling does not change**: the howler is created without a server voice and the browser reads it. Creating never fails because of the budget. If the budget itself cannot be read, the answer is also "no voice" (fail closed for the bill, open for the product).
- **The average cost of ADR-007 is never used as a limit.** It is a thermometer with known biases; the ceiling counts attempts.

## Alternatives considered

- **Advisory lock or `SELECT ... FOR UPDATE` on a counter row:** also correct, but a longer path and a second place that knows the counting rules. One upsert is simpler.
- **A cache counter (Redis, `Cache::increment`):** a new moving part on a 1 GB VM, and it would not survive a restart.
- **Give every failed attempt back:** a failure after the response was charged. Rejected.
- **One reservation per howler, covering its retry:** it lets the ceiling be exceeded by the retries. Rejected, after the review of the first version of this change.
- **A queue for voice generation (a later spike):** it changes the experience (the voice would arrive after the creation) and is not needed for the ceiling to hold.

## Consequences

- The limit is a limit on calls to the provider: a day with many wrong transcripts cannot reach twice the number. A burst of `N` creations with a limit of `L` makes at most `L` calls; the other `N - L` are born without a voice. A test with 10 real processes and a limit of 3 pins it (and fails against a naive read-then-write version).
- A few attempts can be refused when failures are frequent, because failed calls stay counted. That is the point.
- `voice_attempts` is a net count of calls: one given back is subtracted. One howler can account for two.
- The ceiling is per UTC day.

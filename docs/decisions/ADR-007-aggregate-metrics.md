# ADR-007: Aggregate metrics, without tracking anyone

[English](ADR-007-aggregate-metrics.md) · [Português](../pt-BR/decisions/ADR-007-aggregate-metrics.md)

Status: accepted (2026-12-21)
Date: 2026-12-21

## Context

ADR-006 put Google Tag Manager on the write screen only, for a good reason: the share, open and end screens carry a link token or a message. The result is that nobody knows how many howlers are created, how many are opened, how many expire unopened, how often the server voice falls back to the browser's, or what a voice costs. Growth and the voice budget are guesses.

The product's promise is that the message disappears and nothing identifies a person. A measurement system must not weaken it.

## Decision

- **Daily aggregate counters in PostgreSQL**, incremented by the server at the moment of each event. One table, `daily_metrics(day, metric, value)`, primary key `(day, metric)`. **No row per howler**: no token, no IP, no message, no name, no timestamp finer than the day, no visitor identifier. From this table nobody can rebuild a single howler, and a test pins the columns.
- **The counters:**

  | metric | when |
  |--------|------|
  | `created` | a howler is created |
  | `opened` | a howler is opened (once, only for the request that got the content) |
  | `expired` | the hourly purge expires a sealed howler |
  | `reported` | a howler is reported |
  | `voice_generated` | the server voice was made and stored |
  | `voice_fallback` | a howler was created without a server voice, for any reason (no key, daily limit, failure): the browser reads it |
  | `voice_failed` | the voice was attempted and did not work (a subset of `voice_fallback`) |
  | `tokens_in`, `tokens_out` | sums of the tokens of the voice calls that worked |
  | `voice_latency_ms` | sum of the milliseconds those calls took |

- **Increments are one atomic upsert** (`INSERT ... ON CONFLICT DO UPDATE SET value = value + n`), several counters of one event in a single statement. Simultaneous requests never lose a count (a concurrency test with real processes proves it).
- **Measuring never breaks the product**: a failure to record is logged by type only and swallowed.
- **Reading is a command**, `php artisan howler:stats --days=30`, run on the server over SSH: a table per day, the totals and the derived rates (opened, expired, reported and fallback over created; failed over attempts; average voice cost and latency). The cost is an estimate from the token counters and the prices in `config/howler.php` (check them against OpenAI's page).
- **The purge and the retention rules never touch the counters.** Tombstones are deleted after 30 days; the history of the product is not.
- **Nothing leaves the server**, so the cookie notice does not change.

## What is deliberately not measured

- Who: no visitor, device, IP, browser, referrer, country or session. A count of "unique people" is not available and will not be.
- What: no message, name, length of message, language, or time of day of an individual event.
- The path of a single howler: its created, opened and expired events are not linked to each other. Rates over a window are approximate because of that, and that is accepted.
- Anything in the browser (shared, copied, example played, scream back): that would need a frontend event, which ADR-006 limits to the write screen. If it is ever needed it will be a separate decision.

## Alternatives considered

- **One event row per howler (timestamps, status changes):** easy to query, but it is the table that rebuilds a howler's life and invites more columns. Rejected.
- **Analytics on every screen with the token stripped from the address:** fragile, see ADR-006.
- **A self-hosted analytics tool:** another service on a small VM, and it would still see requests. Rejected for now.
- **A dashboard:** out of scope; the command is enough for one person.

## Consequences

- The funnel (created, opened, expired) and the voice's fallback rate and cost are measurable from the day this ships, and only from then: there is no history before it.
- A new metric means a constant in `App\Services\Metrics`; unknown names are rejected in code.
- A day is a UTC day (the application's time zone).
- **The average cost is a thermometer, not an invoice**, and it is biased in two known ways. `tokens_out` mixes the output text tokens (US$ 10 per million) with the audio ones and prices all of them at the audio rate (US$ 64 per million), a slight overestimate. And an attempt that is charged but fails after the response (the words did not match, storage failed) adds no tokens, so the estimate is too low when failures rise. The real bill is OpenAI's. It is also why the daily cost ceiling (#46) reserves attempts before the call and never uses this average as a limit.

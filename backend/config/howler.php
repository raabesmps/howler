<?php

return [
    // A safety net for the OpenAI bill on top of the per-IP limits: after this many voice ATTEMPTS in a day (for everybody; reserved
    // atomically before the call, see App\Services\VoiceBudget), new howlers are created without a server voice and the browser reads them with its own.
    'voice_daily_limit' => (int) env('HOWLER_VOICE_DAILY_LIMIT', 300),

    // What a voice costs, to turn the token counters into a cost estimate in `howler:stats` (US dollars per million tokens).
    // The defaults are the gpt-audio list prices (text input and audio output), checked against OpenAI's pricing page on 2026-12-21.
    // An estimate, not an invoice: output text tokens are priced as audio (slightly high) and a charged attempt that fails after the
    // response adds no tokens (low when failures rise). Never use it as a limit (ADR-007).
    'pricing' => [
        'input_per_million' => (float) env('HOWLER_PRICE_INPUT_PER_MILLION', 2.5),
        'output_per_million' => (float) env('HOWLER_PRICE_OUTPUT_PER_MILLION', 64.0),
    ],

    // Per-IP rate limits. The defaults are the product's; the end-to-end tests raise them so a whole suite can run from one IP.
    'limits' => [
        // Retries of a creation that was already counted (an Idempotency-Key with a stored answer or a claim in progress): they do not use
        // the creation limits, so the browser can keep asking while a slow voice is made, and have their own ceiling (ADR-009).
        'replay_per_minute' => (int) env('HOWLER_REPLAY_PER_MINUTE', 120),
        'create_per_minute' => (int) env('HOWLER_CREATE_PER_MINUTE', 5),
        'create_per_day' => (int) env('HOWLER_CREATE_PER_DAY', 40),
        'access_per_minute' => (int) env('HOWLER_ACCESS_PER_MINUTE', 30),
        'report_per_minute' => (int) env('HOWLER_REPORT_PER_MINUTE', 5),
    ],
];

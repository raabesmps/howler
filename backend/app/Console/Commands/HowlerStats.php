<?php

namespace App\Console\Commands;

use App\Services\Metrics;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Reads the daily aggregate counters (ADR-007): a table per day and the rates that matter. It is the only way the product
 * is measured: run it on the server over SSH. Nothing here can name a howler or a person, because the data cannot.
 */
class HowlerStats extends Command
{
    protected $signature = 'howler:stats {--days=30 : how many days back, today included}';

    protected $description = 'Prints the daily counters and the rates derived from them (open, expiry, fallback, average cost)';

    private const COLUMNS = [
        Metrics::CREATED, Metrics::OPENED, Metrics::EXPIRED, Metrics::VOICE_ATTEMPTS, Metrics::VOICE_GENERATED, Metrics::VOICE_FALLBACK, Metrics::VOICE_FAILED, Metrics::REPORTED,
    ];

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $from = now()->subDays($days - 1)->toDateString();

        /** @var array<string, array<string, int>> $perDay */
        $perDay = [];
        $totals = array_fill_keys(Metrics::ALL, 0);
        foreach (DB::table('daily_metrics')->where('day', '>=', $from)->orderBy('day')->get() as $row) {
            $day = substr((string) $row->day, 0, 10);
            $perDay[$day][$row->metric] = (int) $row->value;
            $totals[$row->metric] = ($totals[$row->metric] ?? 0) + (int) $row->value;
        }

        $rows = [];
        foreach ($perDay as $day => $values) {
            $rows[] = [$day, ...array_map(fn (string $m) => $values[$m] ?? 0, self::COLUMNS)];
        }
        $rows[] = ['total', ...array_map(fn (string $m) => $totals[$m], self::COLUMNS)];
        $this->table(['day', ...self::COLUMNS], $rows);

        $this->line('');
        $this->line("Rates over the last {$days} day(s). A howler created near the start of the window may be opened or expire outside it, so short windows are approximate.");
        $this->table(['rate', 'value'], $this->rates($totals));

        return self::SUCCESS;
    }

    /**
     * @param  array<string, int>  $t
     * @return list<array{string, string}>
     */
    private function rates(array $t): array
    {
        $pct = fn (int $part, int $whole): string => $whole === 0 ? 'n/a' : number_format(100 * $part / $whole, 1).'%';
        $generated = $t[Metrics::VOICE_GENERATED];
        $attempts = $generated + $t[Metrics::VOICE_FAILED];

        $cost = 'n/a';
        $latency = 'n/a';
        if ($generated > 0) {
            $dollars = ($t[Metrics::TOKENS_IN] * (float) config('howler.pricing.input_per_million') + $t[Metrics::TOKENS_OUT] * (float) config('howler.pricing.output_per_million')) / 1_000_000;
            $cost = 'US$ '.number_format($dollars / $generated, 4).' per voice (an estimate from the token counters)';
            $latency = number_format($t[Metrics::VOICE_LATENCY_MS] / $generated / 1000, 1).' s per voice';
        }

        return [
            ['opened / created', $pct($t[Metrics::OPENED], $t[Metrics::CREATED])],
            ['expired / created', $pct($t[Metrics::EXPIRED], $t[Metrics::CREATED])],
            ['reported / created', $pct($t[Metrics::REPORTED], $t[Metrics::CREATED])],
            ['creations answered from an idempotency key (retries)', (string) $t[Metrics::IDEMPOTENT_REPLAY]],
            ['without server voice (fallback) / created', $pct($t[Metrics::VOICE_FALLBACK], $t[Metrics::CREATED])],
            ['voice attempts that failed / attempts', $pct($t[Metrics::VOICE_FAILED], $attempts)],
            ['average voice cost', $cost],
            ['average voice latency', $latency],
        ];
    }
}

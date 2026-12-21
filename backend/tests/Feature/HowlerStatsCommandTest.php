<?php

namespace Tests\Feature;

use App\Services\Metrics;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HowlerStatsCommandTest extends TestCase
{
    use RefreshDatabase;

    private function seedDay(string $day, array $values): void
    {
        foreach ($values as $metric => $value) {
            DB::table('daily_metrics')->insert(['day' => $day, 'metric' => $metric, 'value' => $value]);
        }
    }

    public function test_it_prints_the_days_the_totals_and_the_rates(): void
    {
        config(['howler.pricing' => ['input_per_million' => 2.5, 'output_per_million' => 64.0]]);
        $this->seedDay(now()->toDateString(), [
            Metrics::CREATED => 100, Metrics::OPENED => 80, Metrics::EXPIRED => 10, Metrics::REPORTED => 1,
            Metrics::VOICE_GENERATED => 90, Metrics::VOICE_FALLBACK => 10, Metrics::VOICE_FAILED => 10,
            Metrics::TOKENS_IN => 90 * 300, Metrics::TOKENS_OUT => 90 * 200, Metrics::VOICE_LATENCY_MS => 90 * 4000,
        ]);
        $this->seedDay(now()->subDays(2)->toDateString(), [Metrics::CREATED => 50, Metrics::OPENED => 20]);

        $this->artisan('howler:stats', ['--days' => 30])
            ->expectsOutputToContain('total')
            ->expectsOutputToContain('66.7%')   // 80 + 20 opened of 150 created
            ->expectsOutputToContain('6.7%')    // 10 expired of 150 created
            ->expectsOutputToContain('10.0%')   // 10 failed of 100 attempts
            ->expectsOutputToContain('US$ 0.0136') // (300 * 2.5 + 200 * 64) / 1e6
            ->expectsOutputToContain('4.0 s per voice')
            ->assertSuccessful();
    }

    public function test_the_window_leaves_older_days_out(): void
    {
        $this->seedDay(now()->subDays(40)->toDateString(), [Metrics::CREATED => 999]);
        $this->seedDay(now()->toDateString(), [Metrics::CREATED => 4]);

        $this->artisan('howler:stats', ['--days' => 7])->doesntExpectOutputToContain('999')->assertSuccessful();
    }

    public function test_an_empty_table_prints_n_a_instead_of_dividing_by_zero(): void
    {
        $this->artisan('howler:stats')->expectsOutputToContain('n/a')->assertSuccessful();
    }
}

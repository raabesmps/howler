<?php

namespace Tests\Support;

/**
 * Starts separate PHP processes against the same PostgreSQL, all firing at the same future instant, for the tests that
 * need real concurrency (they cannot run inside the usual rolled-back test transaction: other processes would not see it).
 */
trait RunsWorkers
{
    /**
     * @param  list<string>  $arguments  handed to the worker script after the start instant
     * @param  array<string, string>  $extraEnv  environment for the workers, on top of the database settings
     * @return list<string> what each worker printed
     */
    private function runWorkers(string $script, array $arguments, int $count, array $extraEnv = []): array
    {
        $db = config('database.connections.'.config('database.default'));
        $env = array_merge(getenv(), [
            'APP_ENV' => 'testing',
            'DB_CONNECTION' => 'pgsql',
            'DB_HOST' => $db['host'],
            'DB_PORT' => (string) $db['port'],
            'DB_DATABASE' => $db['database'],
            'DB_USERNAME' => $db['username'],
            'DB_PASSWORD' => $db['password'],
            'DB_URL' => '',
            ...$extraEnv,
        ]);

        // Booting PHP takes a moment, so everyone is told to fire at the same future instant.
        $startAt = microtime(true) + 3.0;
        $processes = [];
        for ($i = 0; $i < $count; $i++) {
            $process = proc_open(
                [PHP_BINARY, __DIR__.'/'.$script, (string) $startAt, ...$arguments],
                [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes,
                base_path(),
                $env,
            );
            $this->assertIsResource($process);
            $processes[] = [$process, $pipes];
        }

        $results = [];
        foreach ($processes as [$process, $pipes]) {
            $results[] = trim(stream_get_contents($pipes[1]).stream_get_contents($pipes[2]));
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($process);
        }

        return $results;
    }
}

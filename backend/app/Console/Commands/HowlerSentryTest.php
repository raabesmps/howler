<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Sentry\State\HubInterface;

/**
 * Sends one test error through the application's own Sentry setup (config/sentry.php and the scrubber), carrying a token-shaped
 * string in its message and as the argument of a call in its trace, so the report in Sentry shows whether the scrubbing works.
 *
 * Not `sentry:test`: that command builds a fresh client on purpose, ignoring this application's options and scrubber, so it proves
 * the DSN works and nothing about what the real reports contain.
 */
class HowlerSentryTest extends Command
{
    protected $signature = 'howler:sentry-test';

    protected $description = 'Send a test error through the real Sentry setup (with a fake token in it) to check the scrubbing in Sentry';

    /** 22 URL-safe characters, the shape of a real token, and obviously not one. */
    public const FAKE_TOKEN = 'FakeTokenForSentryTest';

    public function handle(HubInterface $hub): int
    {
        $client = $hub->getClient();
        if ($client === null || $client->getOptions()->getDsn() === null) {
            $this->error('Sentry is off: there is no SENTRY_LARAVEL_DSN. Nothing was sent.');

            return self::FAILURE;
        }

        try {
            $this->failWith(self::FAKE_TOKEN);
        } catch (\Throwable $e) {
            $id = $hub->captureException($e);
        }
        $client->flush();

        $this->info('Sent event '.($id ?? '(none)').'.');
        $this->line('In Sentry, the event must show "[token]" where the fake token was, and no "vars" on any frame of the stack trace.');
        $this->line('If you can read "'.self::FAKE_TOKEN.'" anywhere in it, the scrubbing is not working: tell the maintainer before turning Sentry on for good.');

        return self::SUCCESS;
    }

    private function failWith(string $token): never
    {
        throw new \RuntimeException("howler sentry test: could not open {$token}");
    }
}

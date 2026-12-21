<?php

/**
 * A separate PHP process for the concurrency test of the voice budget: it waits for the agreed instant, creates a howler
 * with a fake voice generator that records every call in a shared file (so the test can count the calls that would have
 * been charged), and prints "voice" or "novoice".
 *
 * Usage: php create_worker.php <start-at-unix-microtime> <calls-file>
 */

use App\Actions\CreateHowler;
use App\Services\VoiceGenerator;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $startAt, $callsFile] = $argv;

$app->instance(VoiceGenerator::class, new class($callsFile) extends VoiceGenerator
{
    public function __construct(private readonly string $callsFile)
    {
        parent::__construct('sk-fake');
    }

    public function generate(string $text): ?array
    {
        file_put_contents($this->callsFile, getmypid()."\n", FILE_APPEND | LOCK_EX);
        usleep(150_000); // a call takes time: this is what lets a burst overlap

        return ['wav' => 'RIFFfake', 'transcript' => $text, 'tokens' => ['input' => 1, 'output' => 1]];
    }
});

while (microtime(true) < (float) $startAt) {
    usleep(200);
}

try {
    ['voice' => $voice] = $app->make(CreateHowler::class)('SCREAM', null);
    echo $voice ? 'voice' : 'novoice';
} catch (Throwable $e) {
    echo 'error: '.$e->getMessage();
}

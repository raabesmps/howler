<?php

/**
 * A separate PHP process for the concurrency test of the voice budget: it waits for the agreed instant, creates a howler
 * with the real voice generator over a fake network that records every call in a shared file (so the test can count the calls that would have
 * been charged), and prints "voice" or "novoice".
 *
 * Usage: php create_worker.php <start-at-unix-microtime> <calls-file>
 */

use App\Actions\CreateHowler;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Http;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $startAt, $callsFile] = $argv;

// The real generator and the real budget; only the network is fake, and it records every call in the shared file.
config(['services.openai.key' => 'sk-fake']);
Http::fake(function () use ($callsFile) {
    file_put_contents($callsFile, getmypid()."\n", FILE_APPEND | LOCK_EX);
    usleep(150_000); // a call takes time: this is what lets a burst overlap

    return Http::response([
        'choices' => [['message' => ['audio' => ['data' => base64_encode('RIFFfake'), 'transcript' => 'SCREAM']]]],
        'usage' => ['prompt_tokens' => 1, 'completion_tokens' => 1],
    ]);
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

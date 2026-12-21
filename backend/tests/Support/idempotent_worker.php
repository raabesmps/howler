<?php

/**
 * A separate PHP process for the concurrency test of idempotent creation: it waits for the agreed instant, then sends the
 * SAME create request (same Idempotency-Key) through the real HTTP kernel, with the real generator over a fake network that
 * records every call in a shared file. On "in progress" it waits and asks again, as the browser does. Prints "<status>:<token>".
 *
 * Usage: php idempotent_worker.php <start-at-unix-microtime> <calls-file> <idempotency-key>
 */

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $startAt, $callsFile, $key] = $argv;

config(['services.openai.key' => 'sk-fake']);
Http::fake(function () use ($callsFile) {
    file_put_contents($callsFile, getmypid()."\n", FILE_APPEND | LOCK_EX);
    usleep(3_000_000); // a slow voice: long enough for the browser to ask again many times (more than the creation limit per minute)

    return Http::response([
        'choices' => [['message' => ['audio' => ['data' => base64_encode('RIFFfake'), 'transcript' => 'SCREAM']]]],
        'usage' => ['prompt_tokens' => 1, 'completion_tokens' => 1],
    ]);
});

while (microtime(true) < (float) $startAt) {
    usleep(200);
}

$kernel = $app->make(HttpKernel::class);
for ($try = 0; $try < 80; $try++) {
    $request = Request::create('/api/howlers', 'POST', [], [], [], [
        'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_IDEMPOTENCY_KEY' => $key,
    ], json_encode(['message' => 'SCREAM']));
    $response = $kernel->handle($request);
    $body = json_decode($response->getContent(), true) ?? [];

    if ($response->getStatusCode() === 409 && ($body['code'] ?? '') === 'idempotency_in_progress') {
        usleep(300_000);

        continue;
    }
    echo $response->getStatusCode().':'.($body['token'] ?? ($body['message'] ?? ''));
    exit;
}
echo 'gave up';

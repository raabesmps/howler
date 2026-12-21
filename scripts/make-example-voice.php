<?php

/*
 * Remakes the two voices of "Hear an example" (frontend/public/example/example-en-v1.wav and example-pt-v1.wav) with the real voice
 * pipeline (backend/app/Services/VoiceGenerator.php). It costs a few US cents and needs OPENAI_API_KEY in .env.local.
 * Run it where Docker runs (inside WSL on Windows), from the repository root:
 *
 *   docker compose run --rm -v "$PWD/frontend/public/example:/out" -v "$PWD/scripts/make-example-voice.php:/make.php" backend php /make.php
 *
 * The files are cached by browsers for a week under the same name (deploy/Caddyfile), so a remade voice MUST get a new version:
 * change `$version` below AND `EXAMPLE_VERSION` in frontend/src/example/voice.ts, and delete the old files.
 *
 * The lines MUST match `exampleMessage` in frontend/src/i18n.ts, word for word: the words light up in time with the voice.
 */
require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$version = 'v1';

$lines = [
    'en' => 'WHO ATE THE LAST SLICE OF CAKE?! I SAW THE CRUMBS! COME HERE, RIGHT NOW!',
    'pt' => 'QUEM COMEU O ÚLTIMO PEDAÇO DO BOLO?! EU VI AS MIGALHAS! VEM AQUI, AGORA!',
];

$voice = App\Services\VoiceGenerator::fromConfig();
foreach ($lines as $lang => $text) {
    $made = $voice->generate($text);
    if ($made === null) {
        fwrite(STDERR, "$lang: the voice could not be made\n");
        exit(1);
    }
    file_put_contents("/out/example-$lang-$version.wav", $made['wav']);
    echo "$lang: ".strlen($made['wav'])." bytes\n";
}

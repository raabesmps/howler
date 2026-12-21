<?php

namespace App\Actions;

use App\Console\Commands\PurgeHowlers;
use App\Models\Howler;
use App\Services\Metrics;
use App\Services\VoiceBudget;
use App\Services\VoiceGenerator;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Creates a sealed howler and, when it can, its voice. The voice is made now (not when it is opened) so the recipient
 * hears it the instant they tap the seal; it is kept in private storage until the howler is opened, then deleted.
 *
 * A failed voice never fails the howler: it is created without audio and the browser reads it with its own voice.
 */
class CreateHowler
{
    public function __construct(private readonly VoiceGenerator $voice, private readonly VoiceBudget $budget) {}

    /** @return array{howler: Howler, token: string, voice: bool} */
    public function __invoke(string $message, ?string $recipientName): array
    {
        ['howler' => $howler, 'token' => $token] = Howler::createSealed($message, $recipientName);

        $hasVoice = false;
        if ($this->voice->enabled()) {
            $hasVoice = $this->attachVoice($howler, $message);
        }

        // One round trip: the howler, and how its voice ended (the browser's own voice is the fallback, whatever the reason).
        Metrics::record([Metrics::CREATED => 1, $hasVoice ? Metrics::VOICE_GENERATED : Metrics::VOICE_FALLBACK => 1]);

        return ['howler' => $howler, 'token' => $token, 'voice' => $hasVoice];
    }

    private function attachVoice(Howler $howler, string $message): bool
    {
        $started = hrtime(true);
        // Each call to the provider reserves its own share of the daily budget inside generate() (ADR-008).
        $voice = $this->voice->generate($message, $this->budget);
        if ($voice === null) {
            // Refused by the ceiling before any try is not a failed voice; a try that was made and did not work is.
            if ($this->voice->callsMade() > 0) {
                Metrics::increment(Metrics::VOICE_FAILED);
            }

            return false;
        }
        $milliseconds = (int) round((hrtime(true) - $started) / 1_000_000);

        $path = PurgeHowlers::AUDIO_DIRECTORY.'/'.$howler->id.'.wav';
        try {
            Storage::put($path, $voice['wav']);
            $howler->forceFill([
                'audio_path' => $path,
                'voice_settings' => ['model' => VoiceGenerator::MODEL, 'voice' => VoiceGenerator::VOICE, 'tokens' => $voice['tokens']],
            ])->save();
        } catch (Throwable $e) {
            // The file may be orphaned; the hourly purge sweeps it.
            Log::warning('howler voice could not be stored', ['reason' => $e::class]);
            Metrics::increment(Metrics::VOICE_FAILED);

            return false;
        }

        Metrics::record([
            Metrics::TOKENS_IN => $voice['tokens']['input'],
            Metrics::TOKENS_OUT => $voice['tokens']['output'],
            Metrics::VOICE_LATENCY_MS => $milliseconds,
        ]);

        return true;
    }
}

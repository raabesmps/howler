<?php

namespace App\Http\Controllers;

use App\Actions\CreateHowler;
use App\Actions\OpenHowler;
use App\Enums\HowlerStatus;
use App\Exceptions\HowlerNotFound;
use App\Exceptions\HowlerNotOpenable;
use App\Http\Requests\StoreHowlerRequest;
use App\Models\Howler;
use App\Models\HowlerReport;
use App\Services\IdempotencyVault;
use App\Services\IdempotentCreation;
use App\Services\Metrics;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class HowlerController extends Controller
{
    /**
     * Creates a sealed howler. The token is in this response and nowhere else: only its hash is stored.
     *
     * With an Idempotency-Key header a retry of the same attempt gets the same answer and creates and pays nothing again
     * (ADR-009); without it the request behaves as it always did.
     */
    public function store(StoreHowlerRequest $request, CreateHowler $create, IdempotentCreation $idempotent): JsonResponse
    {
        $message = $request->validated('message');
        $recipient = $request->validated('recipient_name');
        $make = function () use ($create, $message, $recipient): array {
            ['howler' => $howler, 'token' => $token, 'voice' => $voice] = $create($message, $recipient);

            return [
                'token' => $token,
                'recipient_name' => $howler->recipient_name,
                'expires_at' => $howler->expires_at->toIso8601String(),
                'voice' => $voice,
            ];
        };

        $key = $request->header('Idempotency-Key');
        if ($key === null) {
            return response()->json($make(), 201)->header('Cache-Control', 'no-store');
        }
        if (! is_string($key) || preg_match('/^[A-Za-z0-9_-]{16,80}$/', $key) !== 1) {
            return response()->json([
                'message' => 'The Idempotency-Key header must be 16 to 80 letters, digits, hyphens or underscores.',
                'errors' => ['idempotency_key' => ['invalid']],
            ], 422)->header('Cache-Control', 'no-store');
        }

        $result = $idempotent->run($key, IdempotencyVault::payloadHash($key, $message, $recipient), $make);

        return match ($result['outcome']) {
            IdempotentCreation::OUTCOME_CREATED => response()->json($result['body'], 201)->header('Cache-Control', 'no-store'),
            IdempotentCreation::OUTCOME_REPLAYED => $this->replayed($result['body']),
            IdempotentCreation::OUTCOME_IN_PROGRESS => response()->json(
                ['message' => 'This howler is still being created.', 'code' => 'idempotency_in_progress'],
                409,
            )->header('Retry-After', '2')->header('Cache-Control', 'no-store'),
            default => response()->json(
                ['message' => 'This Idempotency-Key was already used for a different howler.', 'code' => 'idempotency_conflict'],
                409,
            )->header('Cache-Control', 'no-store'),
        };
    }

    /** @param array<string, mixed> $body */
    private function replayed(array $body): JsonResponse
    {
        Metrics::increment(Metrics::IDEMPOTENT_REPLAY);

        return response()->json($body, 201)->header('Cache-Control', 'no-store')->header('Idempotent-Replayed', 'true');
    }

    /**
     * Reports the state only. It never reveals the content: the message exists only for the one request that opens it.
     * Visiting this link (or a chat app unfurling it) therefore cannot burn or leak anything.
     */
    public function show(string $token): JsonResponse
    {
        $howler = Howler::findByToken($token);
        if ($howler === null) {
            return $this->notFound();
        }

        $status = $howler->effectiveStatus();

        return response()->json([
            'status' => $status->value,
            // The name on the closed envelope is not a secret, but it is gone once the howler is no longer sealed.
            'recipient_name' => $status === HowlerStatus::Sealed ? $howler->recipient_name : null,
        ])->header('Cache-Control', 'no-store');
    }

    /**
     * Delivers the content, once. The first request gets the message and the howler burns; every later one gets 410.
     * It is a POST on purpose: link previews and crawlers only ever issue GETs, so they cannot burn a howler.
     */
    public function open(string $token, OpenHowler $open): JsonResponse
    {
        try {
            $content = $open($token);
        } catch (HowlerNotFound) {
            return $this->notFound();
        } catch (HowlerNotOpenable $e) {
            return response()->json([
                'status' => $e->status->value,
                'message' => $e->status === HowlerStatus::Expired ? 'This howler has expired.' : 'This howler was already delivered.',
            ], 410)->header('Cache-Control', 'no-store');
        }

        return response()->json([
            'message' => $content['message'],
            'recipient_name' => $content['recipient_name'],
            // The voice, delivered with the message and never again: null means the browser reads it with its own voice.
            'audio' => $content['audio'] === null ? null : ['mime' => 'audio/wav', 'data' => base64_encode($content['audio'])],
        ])->header('Cache-Control', 'no-store');
    }

    /**
     * Reports a howler as abusive. Works in any state, because the recipient usually reports after hearing it. The
     * message is already gone by then, so the report keeps the reason only: nothing about the content or the reporter.
     */
    public function report(string $token, Request $request): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', Rule::in(HowlerReport::REASONS)]]);

        $howler = Howler::findByToken($token);
        if ($howler === null) {
            return $this->notFound();
        }

        HowlerReport::create(['howler_id' => $howler->id, 'reason' => $data['reason']]);
        Metrics::increment(Metrics::REPORTED);

        return response()->json(['reported' => true], 201)->header('Cache-Control', 'no-store');
    }

    private function notFound(): JsonResponse
    {
        return response()->json(['message' => 'This howler does not exist.'], 404)->header('Cache-Control', 'no-store');
    }
}

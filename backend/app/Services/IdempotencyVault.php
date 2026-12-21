<?php

namespace App\Services;

use RuntimeException;

/**
 * The cryptography of idempotent creation (ADR-009). The client's Idempotency-Key is the only secret: the server stores a
 * hash of it to find the row and an answer encrypted with a key derived from it, so a database, a backup or a dump holds a
 * token that cannot be read without a value the server does not keep.
 *
 * The lookup hash and the encryption key come from the same key through different, labelled derivations, so one does not
 * reveal the other.
 */
class IdempotencyVault
{
    private const LOOKUP = 'howler.idempotency.lookup.v1';

    private const ENCRYPTION = 'howler.idempotency.encryption.v1';

    private const PAYLOAD = 'howler.idempotency.payload.v1';

    private const CIPHER = 'aes-256-gcm';

    public static function lookupHash(string $key): string
    {
        return bin2hex(hash_hkdf('sha256', $key, 32, self::LOOKUP));
    }

    /**
     * A keyed hash of what the attempt asked for, to tell a retry (same payload) from a reused key (different payload).
     * It is an HMAC whose key is derived from the Idempotency-Key, which the server does not keep: a plain SHA-256 of a short
     * message and a name could be confirmed against a guess (the suggestions are public) by anyone holding a dump.
     * The text is normalised here (trimmed, an empty name is no name), so every caller agrees on what "the same" means.
     */
    public static function payloadHash(string $key, string $message, ?string $recipient): string
    {
        $name = $recipient === null ? '' : trim($recipient);

        return hash_hmac('sha256', trim($message)."\0".$name, hash_hkdf('sha256', $key, 32, self::PAYLOAD));
    }

    /** @param array<string, mixed> $answer */
    public static function seal(string $key, array $answer): string
    {
        $iv = random_bytes(12);
        $cipher = openssl_encrypt(json_encode($answer, JSON_THROW_ON_ERROR), self::CIPHER, self::encryptionKey($key), OPENSSL_RAW_DATA, $iv, $tag);
        if ($cipher === false) {
            throw new RuntimeException('the answer could not be encrypted');
        }

        return base64_encode($iv.$tag.$cipher);
    }

    /** @return array<string, mixed>|null null when it cannot be decrypted (a wrong key or a damaged row) */
    public static function open(string $key, string $sealed): ?array
    {
        $raw = base64_decode($sealed, true);
        if ($raw === false || strlen($raw) < 29) {
            return null;
        }

        $plain = openssl_decrypt(substr($raw, 28), self::CIPHER, self::encryptionKey($key), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
        $decoded = $plain === false ? null : json_decode($plain, true);

        return is_array($decoded) ? $decoded : null;
    }

    private static function encryptionKey(string $key): string
    {
        return hash_hkdf('sha256', $key, 32, self::ENCRYPTION);
    }
}

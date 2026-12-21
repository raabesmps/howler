<?php

namespace Tests\Unit;

use App\Services\IdempotencyVault;
use PHPUnit\Framework\TestCase;

class IdempotencyVaultTest extends TestCase
{
    private const KEY = '3f1c2b9e-7d4a-4c1e-9a55-0b7d6e2f8a10';

    public function test_an_answer_opens_only_with_the_key_that_sealed_it(): void
    {
        $sealed = IdempotencyVault::seal(self::KEY, ['token' => 'abcDEF123', 'voice' => true]);

        $this->assertSame(['token' => 'abcDEF123', 'voice' => true], IdempotencyVault::open(self::KEY, $sealed));
        $this->assertNull(IdempotencyVault::open(self::KEY.'x', $sealed), 'a different key cannot read it');
        $this->assertNull(IdempotencyVault::open(self::KEY, 'not base64 at all!!'));
        $this->assertNull(IdempotencyVault::open(self::KEY, base64_encode('short')));
    }

    public function test_a_damaged_answer_is_refused(): void
    {
        $raw = base64_decode(IdempotencyVault::seal(self::KEY, ['token' => 'abc']));
        $raw[strlen($raw) - 1] = $raw[strlen($raw) - 1] ^ "\x01";

        $this->assertNull(IdempotencyVault::open(self::KEY, base64_encode($raw)), 'the authentication tag catches a changed byte');
    }

    public function test_the_stored_form_does_not_contain_the_token_or_the_key(): void
    {
        $sealed = IdempotencyVault::seal(self::KEY, ['token' => 'TOKEN-TOKEN-TOKEN-22']);

        $this->assertStringNotContainsString('TOKEN-TOKEN-TOKEN-22', $sealed);
        $this->assertStringNotContainsString('TOKEN-TOKEN-TOKEN-22', base64_decode($sealed));
        $this->assertStringNotContainsString(self::KEY, IdempotencyVault::lookupHash(self::KEY));
    }

    public function test_the_lookup_hash_is_stable_and_is_not_the_encryption_key(): void
    {
        $this->assertSame(IdempotencyVault::lookupHash(self::KEY), IdempotencyVault::lookupHash(self::KEY));
        $this->assertNotSame(IdempotencyVault::lookupHash(self::KEY), IdempotencyVault::lookupHash(self::KEY.'x'));
        $this->assertSame(64, strlen(IdempotencyVault::lookupHash(self::KEY)));
        // sealing twice gives different bytes (a fresh nonce each time)
        $this->assertNotSame(IdempotencyVault::seal(self::KEY, ['a' => 1]), IdempotencyVault::seal(self::KEY, ['a' => 1]));
    }

    public function test_the_payload_hash_tells_a_retry_from_a_reused_key(): void
    {
        $k = self::KEY;
        $this->assertSame(IdempotencyVault::payloadHash($k, 'Hi', 'Ana'), IdempotencyVault::payloadHash($k, 'Hi', 'Ana'));
        $this->assertNotSame(IdempotencyVault::payloadHash($k, 'Hi', 'Ana'), IdempotencyVault::payloadHash($k, 'Hi!', 'Ana'));
        $this->assertNotSame(IdempotencyVault::payloadHash($k, 'Hi', 'Ana'), IdempotencyVault::payloadHash($k, 'Hi', null));
        $this->assertNotSame(IdempotencyVault::payloadHash($k, 'ab', 'c'), IdempotencyVault::payloadHash($k, 'a', 'bc'), 'the boundary between the two fields counts');
    }

    public function test_the_payload_hash_is_normalised_so_every_caller_agrees(): void
    {
        $k = self::KEY;
        $this->assertSame(IdempotencyVault::payloadHash($k, 'Hi', 'Ana'), IdempotencyVault::payloadHash($k, '  Hi ', ' Ana '));
        $this->assertSame(IdempotencyVault::payloadHash($k, 'Hi', null), IdempotencyVault::payloadHash($k, 'Hi', '   '), 'an empty name is no name');
    }

    public function test_the_payload_hash_is_keyed_so_a_dump_cannot_confirm_a_guess(): void
    {
        $guess = hash('sha256', "HAPPY BIRTHDAY!\0");

        // a plain hash of a known suggestion would match; the keyed one does not, and depends on the key
        $this->assertNotSame($guess, IdempotencyVault::payloadHash(self::KEY, 'HAPPY BIRTHDAY!', null));
        $this->assertNotSame(IdempotencyVault::payloadHash(self::KEY, 'HAPPY BIRTHDAY!', null), IdempotencyVault::payloadHash(self::KEY.'x', 'HAPPY BIRTHDAY!', null));
        $this->assertSame(64, strlen(IdempotencyVault::payloadHash(self::KEY, 'HAPPY BIRTHDAY!', null)));
    }
}

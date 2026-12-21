<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Remembers, for a few minutes, the answer to a creation, so a retry of the same attempt gets the same link and creates
     * and pays nothing twice (ADR-009). Only hashes and an ENCRYPTED answer: the key that decrypts it is the client's own
     * Idempotency-Key, which the server never stores. There is no howler id and no foreign key: nothing of this row stays next
     * to a howler. Expired rows are deleted by the hourly purge (and are never used before that).
     */
    public function up(): void
    {
        Schema::create('idempotency_keys', function (Blueprint $table) {
            $table->char('key_hash', 64)->primary();
            $table->char('payload_hash', 64);
            $table->text('response')->nullable(); // null while the first request is still creating
            $table->timestampTz('created_at');
            $table->timestampTz('expires_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('idempotency_keys');
    }
};

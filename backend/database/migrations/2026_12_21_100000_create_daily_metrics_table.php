<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Aggregate counters, one row per (day, metric) and nothing else (ADR-007). There is no howler id, no token, no IP,
     * no message, no name and no visitor identifier here: from this table nobody can rebuild a single howler. It is the
     * product's history, so the purge and the retention rules never touch it.
     */
    public function up(): void
    {
        Schema::create('daily_metrics', function (Blueprint $table) {
            $table->date('day');
            $table->string('metric', 32);
            $table->unsignedBigInteger('value')->default(0);
            $table->primary(['day', 'metric']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_metrics');
    }
};

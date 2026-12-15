<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crypto_incoming_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('asset', 16);
            $table->string('network', 32);
            $table->string('txid', 128);
            $table->string('to_address', 128);
            $table->string('amount', 64);
            $table->boolean('confirmed')->default(false);
            $table->unsignedInteger('confirmations')->nullable();
            $table->timestamp('occurred_at')->nullable();
            $table->timestamp('detected_at');
            $table->timestamp('last_seen_at');
            $table->json('raw')->nullable();
            $table->timestamps();

            $table->unique(['asset', 'txid']);
            $table->index(['asset', 'to_address']);
            $table->index('detected_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crypto_incoming_transactions');
    }
};

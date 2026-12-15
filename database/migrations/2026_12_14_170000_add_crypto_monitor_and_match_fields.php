<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crypto_address_monitors', function (Blueprint $table) {
            $table->id();
            $table->string('asset', 16);
            $table->string('address', 128);
            $table->timestamp('monitored_from_at');
            $table->timestamps();

            $table->unique(['asset', 'address']);
        });

        Schema::table('crypto_incoming_transactions', function (Blueprint $table) {
            $table->string('match_status', 32)->default('unmatched')->after('raw');
            $table->foreignId('order_payment_id')
                ->nullable()
                ->after('match_status')
                ->constrained('order_payments')
                ->nullOnDelete();
            $table->timestamp('matched_at')->nullable()->after('order_payment_id');
            $table->string('match_note', 255)->nullable()->after('matched_at');

            $table->index('match_status');
        });
    }

    public function down(): void
    {
        Schema::table('crypto_incoming_transactions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('order_payment_id');
            $table->dropColumn(['match_status', 'matched_at', 'match_note']);
        });

        Schema::dropIfExists('crypto_address_monitors');
    }
};

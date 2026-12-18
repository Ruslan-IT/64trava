<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('crypto_incoming_transactions', function (Blueprint $table) {
            $table->boolean('is_late')->default(false)->after('match_note');
            $table->string('match_source', 16)->nullable()->after('is_late');
            $table->foreignId('matched_by')
                ->nullable()
                ->after('match_source')
                ->constrained('users')
                ->nullOnDelete();
            $table->string('match_comment', 500)->nullable()->after('matched_by');
        });
    }

    public function down(): void
    {
        Schema::table('crypto_incoming_transactions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('matched_by');
            $table->dropColumn(['is_late', 'match_source', 'match_comment']);
        });
    }
};

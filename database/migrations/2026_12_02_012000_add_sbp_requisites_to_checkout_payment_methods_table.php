<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('checkout_payment_methods', function (Blueprint $table) {
            $table->string('recipient_name')->nullable()->after('details');
            $table->string('sbp_phone')->nullable()->after('recipient_name');
            $table->string('card_number')->nullable()->after('sbp_phone');
            $table->string('bank_name')->nullable()->after('card_number');
        });
    }

    public function down(): void
    {
        Schema::table('checkout_payment_methods', function (Blueprint $table) {
            $table->dropColumn([
                'recipient_name',
                'sbp_phone',
                'card_number',
                'bank_name',
            ]);
        });
    }
};

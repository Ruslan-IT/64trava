<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_payments', function (Blueprint $table) {
            $table->string('provider', 32)->nullable()->after('payment_method')->index();
            $table->string('external_id')->nullable()->after('provider')->index();
            $table->string('hosted_url', 2048)->nullable()->after('external_id');
            $table->decimal('charge_amount', 12, 2)->nullable()->after('amount');
            $table->string('charge_currency', 8)->nullable()->after('charge_amount');
            $table->decimal('fx_rate', 16, 6)->nullable()->after('charge_currency');
            $table->string('fx_source')->nullable()->after('fx_rate');
            $table->timestamp('fx_fetched_at')->nullable()->after('fx_source');
            $table->string('pay_currency', 32)->nullable()->after('fx_fetched_at');
            $table->string('pay_amount', 64)->nullable()->after('pay_currency');
            $table->timestamp('expires_at')->nullable()->after('pay_amount');
        });
    }

    public function down(): void
    {
        Schema::table('order_payments', function (Blueprint $table) {
            $table->dropColumn([
                'provider',
                'external_id',
                'hosted_url',
                'charge_amount',
                'charge_currency',
                'fx_rate',
                'fx_source',
                'fx_fetched_at',
                'pay_currency',
                'pay_amount',
                'expires_at',
            ]);
        });
    }
};

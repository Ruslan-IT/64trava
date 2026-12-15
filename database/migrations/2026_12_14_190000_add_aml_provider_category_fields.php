<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('crypto_incoming_transactions')
            && ! Schema::hasColumn('crypto_incoming_transactions', 'aml_provider_category')
        ) {
            Schema::table('crypto_incoming_transactions', function (Blueprint $table) {
                $table->string('aml_provider_category', 16)->nullable()->after('aml_risk_score');
            });
        }

        if (Schema::hasTable('crypto_aml_checks')
            && ! Schema::hasColumn('crypto_aml_checks', 'provider_category')
        ) {
            Schema::table('crypto_aml_checks', function (Blueprint $table) {
                $table->string('provider_category', 16)->nullable()->after('risk_score');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('crypto_incoming_transactions')
            && Schema::hasColumn('crypto_incoming_transactions', 'aml_provider_category')
        ) {
            Schema::table('crypto_incoming_transactions', function (Blueprint $table) {
                $table->dropColumn('aml_provider_category');
            });
        }

        if (Schema::hasTable('crypto_aml_checks')
            && Schema::hasColumn('crypto_aml_checks', 'provider_category')
        ) {
            Schema::table('crypto_aml_checks', function (Blueprint $table) {
                $table->dropColumn('provider_category');
            });
        }
    }
};

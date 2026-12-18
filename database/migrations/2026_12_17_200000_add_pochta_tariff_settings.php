<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('package_weight_settings')) {
            Schema::table('package_weight_settings', function (Blueprint $table) {
                if (! Schema::hasColumn('package_weight_settings', 'origin_postal_code')) {
                    $table->string('origin_postal_code', 16)->nullable()->after('postal_packaging_weight_g');
                }
                if (! Schema::hasColumn('package_weight_settings', 'domestic_object_code')) {
                    $table->string('domestic_object_code', 16)->nullable()->after('origin_postal_code');
                }
                if (! Schema::hasColumn('package_weight_settings', 'international_object_code')) {
                    $table->string('international_object_code', 16)->nullable()->after('domestic_object_code');
                }
            });
        }

        if (Schema::hasTable('countries') && ! Schema::hasColumn('countries', 'pochta_country_code')) {
            Schema::table('countries', function (Blueprint $table) {
                $table->unsignedInteger('pochta_country_code')->nullable()->after('iso2');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('package_weight_settings')) {
            Schema::table('package_weight_settings', function (Blueprint $table) {
                foreach (['international_object_code', 'domestic_object_code', 'origin_postal_code'] as $column) {
                    if (Schema::hasColumn('package_weight_settings', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }

        if (Schema::hasTable('countries') && Schema::hasColumn('countries', 'pochta_country_code')) {
            Schema::table('countries', function (Blueprint $table) {
                $table->dropColumn('pochta_country_code');
            });
        }
    }
};

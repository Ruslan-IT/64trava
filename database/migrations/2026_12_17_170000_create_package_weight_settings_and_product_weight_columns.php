<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('package_weight_settings')) {
            Schema::create('package_weight_settings', function (Blueprint $table) {
                $table->id();
                $table->decimal('average_seed_weight_g', 12, 6)->default('0.020000');
                $table->decimal('postal_packaging_weight_g', 12, 4)->default('10.0000');
                $table->timestamps();
            });
        }

        if (Schema::hasTable('products')) {
            Schema::table('products', function (Blueprint $table) {
                if (! Schema::hasColumn('products', 'unit_packaging_weight_g')) {
                    $table->decimal('unit_packaging_weight_g', 12, 4)->nullable()->after('stock');
                }
                if (! Schema::hasColumn('products', 'weight_g')) {
                    $table->decimal('weight_g', 12, 4)->nullable()->after('unit_packaging_weight_g');
                }
            });
        }

        if (Schema::hasTable('product_variants')) {
            Schema::table('product_variants', function (Blueprint $table) {
                if (! Schema::hasColumn('product_variants', 'unit_packaging_weight_g')) {
                    $table->decimal('unit_packaging_weight_g', 12, 4)->nullable()->after('stock');
                }
                if (! Schema::hasColumn('product_variants', 'weight_g')) {
                    $table->decimal('weight_g', 12, 4)->nullable()->after('unit_packaging_weight_g');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('product_variants')) {
            Schema::table('product_variants', function (Blueprint $table) {
                if (Schema::hasColumn('product_variants', 'weight_g')) {
                    $table->dropColumn('weight_g');
                }
                if (Schema::hasColumn('product_variants', 'unit_packaging_weight_g')) {
                    $table->dropColumn('unit_packaging_weight_g');
                }
            });
        }

        if (Schema::hasTable('products')) {
            Schema::table('products', function (Blueprint $table) {
                if (Schema::hasColumn('products', 'weight_g')) {
                    $table->dropColumn('weight_g');
                }
                if (Schema::hasColumn('products', 'unit_packaging_weight_g')) {
                    $table->dropColumn('unit_packaging_weight_g');
                }
            });
        }

        Schema::dropIfExists('package_weight_settings');
    }
};

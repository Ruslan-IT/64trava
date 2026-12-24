<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('promo_codes')) {
            Schema::create('promo_codes', function (Blueprint $table) {
                $table->id();
                $table->string('code', 50)->unique();
                $table->decimal('amount', 10, 2)->default(0);
                $table->string('status', 20)->default('active');
                $table->dateTime('expires_at')->nullable();
                $table->dateTime('used_at')->nullable();
                $table->string('order_number', 64)->nullable()->index();
                $table->dateTime('activated_at')->nullable();
                $table->timestamps();
            });

            return;
        }

        Schema::table('promo_codes', function (Blueprint $table) {
            if (! Schema::hasColumn('promo_codes', 'order_number')) {
                $table->string('order_number', 64)->nullable()->index();
            }

            if (! Schema::hasColumn('promo_codes', 'activated_at')) {
                $table->dateTime('activated_at')->nullable();
            }
        });

        DB::table('promo_codes')
            ->whereNull('activated_at')
            ->update([
                'activated_at' => DB::raw('COALESCE(created_at, CURRENT_TIMESTAMP)'),
            ]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('promo_codes')) {
            return;
        }

        Schema::table('promo_codes', function (Blueprint $table) {
            if (Schema::hasColumn('promo_codes', 'order_number')) {
                $table->dropColumn('order_number');
            }

            if (Schema::hasColumn('promo_codes', 'activated_at')) {
                $table->dropColumn('activated_at');
            }
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('checkout_delivery_methods', function (Blueprint $table) {
            $table->string('image')->nullable()->after('additional_text');
        });
    }

    public function down(): void
    {
        Schema::table('checkout_delivery_methods', function (Blueprint $table) {
            $table->dropColumn('image');
        });
    }
};

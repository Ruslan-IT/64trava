<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('checkout_delivery_methods', function (Blueprint $table) {
            $table->json('city_scopes')->nullable()->after('image');
        });

        $scopesBySlug = [
            'moscow-courier' => ['moscow'],
            'spb-courier' => ['saint-petersburg'],
            'tk-courier-address' => ['moscow', 'saint-petersburg', 'other'],
            'tk-pickup' => ['moscow', 'saint-petersburg', 'other'],
            'russian-post' => ['moscow', 'saint-petersburg', 'other'],
        ];

        foreach ($scopesBySlug as $slug => $scopes) {
            DB::table('checkout_delivery_methods')
                ->where('slug', $slug)
                ->update([
                    'city_scopes' => json_encode($scopes, JSON_UNESCAPED_UNICODE),
                    'updated_at' => now(),
                ]);
        }
    }

    public function down(): void
    {
        Schema::table('checkout_delivery_methods', function (Blueprint $table) {
            $table->dropColumn('city_scopes');
        });
    }
};

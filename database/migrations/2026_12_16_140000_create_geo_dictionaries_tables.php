<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('countries')) {
            Schema::create('countries', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('iso2', 2)->nullable()->unique();
                $table->string('slug', 64)->unique();
                $table->boolean('is_active')->default(true);
                $table->boolean('has_region_directory')->default(false);
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();

                $table->index(['is_active', 'sort_order']);
            });
        }

        if (! Schema::hasTable('regions')) {
            Schema::create('regions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('country_id')->constrained('countries')->cascadeOnDelete();
                $table->string('name');
                $table->string('fias_id', 36)->nullable()->unique();
                $table->string('region_code', 8)->nullable();
                $table->boolean('is_active')->default(true);
                $table->boolean('is_manual')->default(false);
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();

                $table->unique(['country_id', 'name']);
                $table->index(['country_id', 'is_active', 'sort_order']);
                $table->index('region_code');
            });
        }

        if (! Schema::hasTable('cities')) {
            Schema::create('cities', function (Blueprint $table) {
                $table->id();
                $table->foreignId('region_id')->constrained('regions')->cascadeOnDelete();
                $table->string('name');
                $table->string('fias_id', 36)->nullable()->unique();
                $table->string('type_name', 32)->nullable();
                $table->unsignedTinyInteger('gar_level')->nullable();
                $table->boolean('is_active')->default(true);
                $table->boolean('is_manual')->default(false);
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();

                $table->index(['region_id', 'is_active', 'name']);
                $table->index(['region_id', 'name']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('cities');
        Schema::dropIfExists('regions');
        Schema::dropIfExists('countries');
    }
};

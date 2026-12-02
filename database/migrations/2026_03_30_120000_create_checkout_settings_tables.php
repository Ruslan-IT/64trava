<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('checkout_delivery_methods', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->text('short_description')->nullable();
            $table->text('additional_text')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('checkout_delivery_fields', function (Blueprint $table) {
            $table->id();
            $table->foreignId('checkout_delivery_method_id')
                ->constrained('checkout_delivery_methods')
                ->cascadeOnDelete();
            $table->string('field_key');
            $table->string('label');
            $table->string('placeholder')->nullable();
            $table->text('helper_text')->nullable();
            $table->boolean('is_required')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->string('contact_group')->nullable();
            $table->timestamps();

            $table->unique(
                ['checkout_delivery_method_id', 'field_key'],
                'checkout_delivery_fields_method_key_unique'
            );
        });

        Schema::create('checkout_payment_methods', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->text('warning_text')->nullable();
            $table->text('details')->nullable();
            $table->decimal('prepayment_threshold', 12, 2)->nullable();
            $table->text('prepayment_warning')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('checkout_delivery_payment', function (Blueprint $table) {
            $table->id();
            $table->foreignId('checkout_delivery_method_id')
                ->constrained('checkout_delivery_methods')
                ->cascadeOnDelete();
            $table->foreignId('checkout_payment_method_id')
                ->constrained('checkout_payment_methods')
                ->cascadeOnDelete();
            $table->unsignedInteger('sort_order')->default(0);

            $table->unique(
                ['checkout_delivery_method_id', 'checkout_payment_method_id'],
                'checkout_delivery_payment_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('checkout_delivery_payment');
        Schema::dropIfExists('checkout_delivery_fields');
        Schema::dropIfExists('checkout_payment_methods');
        Schema::dropIfExists('checkout_delivery_methods');
    }
};

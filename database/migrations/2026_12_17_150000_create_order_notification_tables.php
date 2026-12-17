<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('order_notification_settings')) {
            Schema::create('order_notification_settings', function (Blueprint $table) {
                $table->id();
                $table->string('manager_email')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('order_mail_dispatches')) {
            Schema::create('order_mail_dispatches', function (Blueprint $table) {
                $table->id();
                $table->string('order_number', 64);
                $table->string('recipient_type', 32);
                $table->string('recipient_email');
                $table->string('status', 32);
                $table->text('error_message')->nullable();
                $table->timestamps();

                $table->unique(['order_number', 'recipient_type']);
                $table->index('order_number');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('order_mail_dispatches');
        Schema::dropIfExists('order_notification_settings');
    }
};

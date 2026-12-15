<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('crypto_incoming_transactions')) {
            Schema::table('crypto_incoming_transactions', function (Blueprint $table) {
                if (! Schema::hasColumn('crypto_incoming_transactions', 'aml_status')) {
                    $table->string('aml_status', 32)->default('none');
                }
                if (! Schema::hasColumn('crypto_incoming_transactions', 'aml_risk_score')) {
                    $table->unsignedSmallInteger('aml_risk_score')->nullable();
                }
                if (! Schema::hasColumn('crypto_incoming_transactions', 'aml_checked_at')) {
                    $table->timestamp('aml_checked_at')->nullable();
                }
            });

            $indexes = collect(Schema::getIndexes('crypto_incoming_transactions'))
                ->pluck('name')
                ->all();

            if (! in_array('crypto_incoming_transactions_aml_status_index', $indexes, true)) {
                Schema::table('crypto_incoming_transactions', function (Blueprint $table) {
                    $table->index('aml_status');
                });
            }
        }

        if (! Schema::hasTable('crypto_aml_checks')) {
            Schema::create('crypto_aml_checks', function (Blueprint $table) {
                $table->id();
                $table->foreignId('crypto_incoming_transaction_id')
                    ->constrained('crypto_incoming_transactions')
                    ->cascadeOnDelete();
                $table->foreignId('order_payment_id')
                    ->nullable()
                    ->constrained('order_payments')
                    ->nullOnDelete();
                $table->string('provider', 32)->default('getblock');
                $table->string('network', 16);
                $table->string('asset', 16);
                $table->string('txid', 128);
                $table->string('status', 32);
                $table->unsignedSmallInteger('risk_score')->nullable();
                $table->string('report_id', 64)->nullable();
                $table->json('request_context')->nullable();
                $table->json('response_payload')->nullable();
                $table->string('error_message', 500)->nullable();
                $table->timestamp('checked_at')->nullable();
                $table->timestamps();

                $table->index(['txid', 'asset']);
                $table->index('status');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crypto_aml_checks');

        if (! Schema::hasTable('crypto_incoming_transactions')) {
            return;
        }

        Schema::table('crypto_incoming_transactions', function (Blueprint $table) {
            $indexes = collect(Schema::getIndexes('crypto_incoming_transactions'))
                ->pluck('name')
                ->all();
            if (in_array('crypto_incoming_transactions_aml_status_index', $indexes, true)) {
                $table->dropIndex(['aml_status']);
            }
        });

        Schema::table('crypto_incoming_transactions', function (Blueprint $table) {
            $drop = [];
            foreach (['aml_status', 'aml_risk_score', 'aml_checked_at'] as $col) {
                if (Schema::hasColumn('crypto_incoming_transactions', $col)) {
                    $drop[] = $col;
                }
            }
            if ($drop !== []) {
                $table->dropColumn($drop);
            }
        });
    }
};

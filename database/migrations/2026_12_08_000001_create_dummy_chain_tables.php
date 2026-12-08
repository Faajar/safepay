<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wallets', function (Blueprint $table) {
            $table->unsignedBigInteger('balance')->default(1_000_000)->after('wallet_address');
        });

        Schema::create('simulated_escrows', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('contract_id')->unique();
            $table->string('buyer');
            $table->string('seller');
            $table->unsignedBigInteger('amount');
            $table->string('status')->default('FUNDED');
            $table->unsignedBigInteger('deadline');
            $table->timestamps();
        });

        Schema::create('simulated_receipts', function (Blueprint $table) {
            $table->id();
            $table->string('tx_hash')->unique();
            $table->unsignedBigInteger('block_number');
            $table->string('from_address');
            $table->string('to_address');
            $table->unsignedBigInteger('gas_used')->default(52000);
            $table->string('status')->default('0x1');
            $table->string('event_type');
            $table->unsignedBigInteger('contract_id');
            $table->json('payload')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('simulated_receipts');
        Schema::dropIfExists('simulated_escrows');

        Schema::table('wallets', function (Blueprint $table) {
            $table->dropColumn('balance');
        });
    }
};

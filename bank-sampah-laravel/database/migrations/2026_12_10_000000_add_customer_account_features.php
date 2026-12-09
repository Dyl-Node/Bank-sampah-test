<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nasabah', function (Blueprint $table) {
            $table->unsignedInteger('target_tabungan')->nullable();
        });

        Schema::create('withdrawal_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('nasabah_id')->constrained('nasabah')->cascadeOnDelete();
            $table->unsignedInteger('jumlah');
            $table->string('status', 20)->default('pending');
            $table->string('catatan_admin', 500)->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->index(['nasabah_id', 'status']);
        });

        Schema::table('transaksi', function (Blueprint $table) {
            $table->foreignId('withdrawal_request_id')
                ->nullable()
                ->unique()
                ->constrained('withdrawal_requests')
                ->cascadeOnDelete();
        });

        Schema::create('customer_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 40);
            $table->string('title', 120);
            $table->string('message', 255);
            $table->json('data')->nullable();
            $table->string('deduplication_key')->nullable()->unique();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'read_at', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_notifications');

        Schema::table('transaksi', function (Blueprint $table) {
            $table->dropForeign(['withdrawal_request_id']);
            $table->dropUnique(['withdrawal_request_id']);
            $table->dropColumn('withdrawal_request_id');
        });

        Schema::dropIfExists('withdrawal_requests');

        Schema::table('nasabah', function (Blueprint $table) {
            $table->dropColumn('target_tabungan');
        });
    }
};

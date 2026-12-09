<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nasabah', function (Blueprint $t) {
            $t->unsignedBigInteger('id')->primary();
            $t->string('nama', 120);
            $t->string('alamat', 120);
            $t->string('hp', 20);
        });
        Schema::create('kategori', function (Blueprint $t) {
            $t->unsignedBigInteger('id')->primary();
            $t->string('nama', 120);
            $t->unsignedInteger('harga');
            $t->string('icon', 40);
        });
        Schema::create('transaksi', function (Blueprint $t) {
            $t->id();
            $t->date('tgl');
            $t->unsignedBigInteger('nid');
            $t->enum('jenis', ['setor', 'tarik']);
            $t->unsignedBigInteger('kid')->nullable();
            $t->decimal('berat', 10, 2)->nullable();
            $t->unsignedInteger('jumlah');
            $t->foreign('nid')->references('id')->on('nasabah')->cascadeOnDelete();
            $t->foreign('kid')->references('id')->on('kategori');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transaksi');
        Schema::dropIfExists('kategori');
        Schema::dropIfExists('nasabah');
    }
};

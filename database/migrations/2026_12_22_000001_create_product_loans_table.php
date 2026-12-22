<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        if (!Schema::hasTable('product_loans')) {
            Schema::create('product_loans', function (Blueprint $table) {
                $table->id();
                $table->integer('cabang_id')->default(1)->index();
                $table->unsignedBigInteger('workers_id')->nullable()->index();
                $table->unsignedBigInteger('user_id')->nullable()->index();
                $table->unsignedBigInteger('products_id')->nullable()->index();
                $table->string('product_name');
                $table->integer('qty')->default(1);
                $table->bigInteger('harga_jual')->default(0);
                $table->bigInteger('total_harga')->default(0);
                $table->date('tanggal_pinjam');
                $table->date('tanggal_kembali')->nullable();
                $table->string('status', 30)->default('Dipinjam'); // Dipinjam, Dikembalikan, Potongan Gaji
                $table->text('keterangan')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->softDeletes();
                $table->timestamps();
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('product_loans');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        if (Schema::hasTable('store_settings')) {
            Schema::table('store_settings', function (Blueprint $table) {
                if (!Schema::hasColumn('store_settings', 'is_edit_transaksi_admin')) {
                    $table->tinyInteger('is_edit_transaksi_admin')->default(0)->after('is_edit_transaksi');
                }
                if (!Schema::hasColumn('store_settings', 'is_edit_transaksi_teknisi')) {
                    $table->tinyInteger('is_edit_transaksi_teknisi')->default(0)->after('is_edit_transaksi_admin');
                }
                if (!Schema::hasColumn('store_settings', 'is_edit_transaksi_sales')) {
                    $table->tinyInteger('is_edit_transaksi_sales')->default(0)->after('is_edit_transaksi_teknisi');
                }
            });

            DB::table('store_settings')->update([
                'is_edit_transaksi_admin' => DB::raw('COALESCE(is_edit_transaksi, 0)'),
                'is_edit_transaksi_teknisi' => DB::raw('COALESCE(is_edit_transaksi, 0)'),
                'is_edit_transaksi_sales' => DB::raw('COALESCE(is_edit_transaksi, 0)'),
            ]);
        }
    }

    public function down()
    {
        if (Schema::hasTable('store_settings')) {
            Schema::table('store_settings', function (Blueprint $table) {
                foreach (['is_edit_transaksi_admin', 'is_edit_transaksi_teknisi', 'is_edit_transaksi_sales'] as $col) {
                    if (Schema::hasColumn('store_settings', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};

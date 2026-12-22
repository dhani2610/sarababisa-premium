<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class StoreSetting extends Model
{
    protected $fillable = [
        'owner',
        'nama_toko',
        'deskripsi_toko',
        'alamat_toko',
        'nomor_hp_toko',
        'link_toko',
        'bank',
        'rekening',
        'pemilik_rekening',
        'is_tax',
        'ppn',
        'is_bonus',
        'is_edit_transaksi',
        'is_edit_transaksi_admin',
        'is_edit_transaksi_teknisi',
        'is_edit_transaksi_sales',
        'approval_hapus_transaksi',
        'is_edit_produk',
        'token_bot',
        'chat_id',
        'report_time',
        'fonnte',
        'is_modal',
        'active_setting_absensi',
        'jam_masuk',
        'jam_pulang',
        'hari_absen',
        'nominal_potongan_tidak_absen',
        'nominal_potongan_izin',
        'nominal_potongan_alfa',
        'nominal_potongan_sakit',
        'nominal_overtime',
        'cabang_id',
        'is_profit',
        'is_profit_produk',
        'is_modal_produk',
        'is_bonus_produk',
        'backup_email',
    ];

}

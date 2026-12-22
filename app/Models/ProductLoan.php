<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProductLoan extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'cabang_id',
        'workers_id',
        'user_id',
        'products_id',
        'product_name',
        'qty',
        'harga_jual',
        'total_harga',
        'tanggal_pinjam',
        'tanggal_kembali',
        'status',
        'keterangan',
        'created_by',
    ];

    public function worker()
    {
        return $this->belongsTo(Worker::class, 'workers_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function product()
    {
        return $this->belongsTo(Product::class, 'products_id');
    }

    public function cabang()
    {
        return $this->belongsTo(Cabang::class, 'cabang_id');
    }
}

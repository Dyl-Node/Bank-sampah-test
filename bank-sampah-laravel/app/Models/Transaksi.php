<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Transaksi extends Model
{
    protected $table = 'transaksi';

    protected $guarded = [];

    public $timestamps = false;

    protected $casts = [
        'nid' => 'integer',
        'kid' => 'integer',
        'berat' => 'float',
        'jumlah' => 'integer',
        'withdrawal_request_id' => 'integer',
    ];

    public function kategori(): BelongsTo
    {
        return $this->belongsTo(Kategori::class, 'kid');
    }

    public function permintaanPenarikan(): BelongsTo
    {
        return $this->belongsTo(PermintaanPenarikan::class, 'withdrawal_request_id');
    }
}

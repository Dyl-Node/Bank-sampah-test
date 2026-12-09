<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Nasabah extends Model
{
    protected $table = 'nasabah';

    protected $guarded = [];

    public $timestamps = false;

    public $incrementing = false;

    protected $casts = ['id' => 'integer', 'user_id' => 'integer'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function transaksi(): HasMany
    {
        return $this->hasMany(Transaksi::class, 'nid');
    }

    public function permintaanPenarikan(): HasMany
    {
        return $this->hasMany(PermintaanPenarikan::class);
    }
}

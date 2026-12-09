<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class PermintaanPenarikan extends Model
{
    protected $table = 'withdrawal_requests';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'jumlah' => 'integer',
            'reviewed_at' => 'datetime',
        ];
    }

    public function nasabah(): BelongsTo
    {
        return $this->belongsTo(Nasabah::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function transaksi(): HasOne
    {
        return $this->hasOne(Transaksi::class, 'withdrawal_request_id');
    }
}

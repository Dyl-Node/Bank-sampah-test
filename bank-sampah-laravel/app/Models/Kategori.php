<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Kategori extends Model
{
    protected $table = 'kategori';
    protected $guarded = [];
    public $timestamps = false;
    public $incrementing = false;
    protected $casts = ['id' => 'integer', 'harga' => 'integer'];
}

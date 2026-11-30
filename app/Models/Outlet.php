<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Outlet extends Model
{
    protected $table = 'outlets';

    protected $fillable = [
        'kode_stand',
        'nama_stand',
        'wilayah_laporan',
        'blok_wa',
        'urutan_tampil',
        'punya_amkopi',
        'urutan_amkopi_wa',
        'tampilkan_csdng_wa',
        'tampilkan_ptt_wa',
        'is_premium',
        'price_tier',
        'status_aktif',
    ];

    protected $casts = [
        'punya_amkopi' => 'boolean',
        'tampilkan_csdng_wa' => 'boolean',
        'tampilkan_ptt_wa' => 'boolean',
        'is_premium' => 'boolean',
        'status_aktif' => 'boolean',
    ];
}

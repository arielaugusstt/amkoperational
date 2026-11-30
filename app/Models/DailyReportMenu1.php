<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DailyReportMenu1 extends Model
{
    protected $table = 'daily_reports_menu1';

    protected $fillable = [
        'stand_id',
        'tanggal',
        'spg_list',
        'nominal_per_kategori',
        'penjualan_tambahan',
        'total_semua_penjualan',
        'nominal_qris',
        'nominal_tunai',
        'biaya_harian',
        'total_biaya',
        'sisa_setoran_tunai',
        'qris_proof_base64',
        'qris_proof_path',
        'qty_per_item',
        'submitted_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'spg_list' => 'array',
            'nominal_per_kategori' => 'array',
            'penjualan_tambahan' => 'array',
            'biaya_harian' => 'array',
            'qty_per_item' => 'array',
            'total_semua_penjualan' => 'integer',
            'nominal_qris' => 'integer',
            'nominal_tunai' => 'integer',
            'total_biaya' => 'integer',
            'sisa_setoran_tunai' => 'integer',
        ];
    }

    public function stand()
    {
        return $this->belongsTo(MasterStand::class, 'stand_id');
    }

    public function submitter()
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }
}

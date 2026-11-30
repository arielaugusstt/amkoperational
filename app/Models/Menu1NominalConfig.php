<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Menu1NominalConfig extends Model
{
    protected $table = 'menu1_nominal_configs';

    protected $fillable = [
        'kode_kategori',
        'label_input_nominal',
        'keterangan_bantu',
        'urutan',
        'status_aktif',
    ];

    protected function casts(): array
    {
        return [
            'status_aktif' => 'boolean',
            'urutan' => 'integer',
        ];
    }
}

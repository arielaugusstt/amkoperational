<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Menu1QtyConfig extends Model
{
    protected $table = 'menu1_qty_configs';

    protected $fillable = [
        'kode_qty_menu1',
        'label_input_qty',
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

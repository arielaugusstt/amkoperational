<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Menu2StandPrice extends Model
{
    protected $table = 'menu2_stand_prices';

    protected $fillable = ['stand_id', 'menu2_item_id', 'harga_khusus'];

    protected function casts(): array
    {
        return [
            'harga' => 'integer',
        ];
    }
}

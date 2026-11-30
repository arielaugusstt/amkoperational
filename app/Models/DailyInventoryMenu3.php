<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DailyInventoryMenu3 extends Model
{
    protected $table = 'daily_inventories_menu3';

    protected $fillable = [
        'stand_id',
        'tanggal',
        'menu1_report_id',
        'inventory_items',
        'submitted_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'inventory_items' => 'array',
        ];
    }

    public function stand()
    {
        return $this->belongsTo(MasterStand::class, 'stand_id');
    }
}

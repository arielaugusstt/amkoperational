<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RecipeMenuMapping extends Model
{
    protected $table = 'recipe_menu_mappings';

    protected $fillable = ['menu2_item_id', 'batch_id', 'takaran_ml_per_porsi', 'keterangan'];

    protected function casts(): array
    {
        return [
            'nilai_takaran' => 'float',
        ];
    }
}

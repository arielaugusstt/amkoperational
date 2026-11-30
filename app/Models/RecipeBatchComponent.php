<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RecipeBatchComponent extends Model
{
    protected $table = 'recipe_batch_components';

    protected $fillable = ['batch_id', 'ingredient_id', 'takaran_per_batch', 'satuan_pakai'];

    protected function casts(): array
    {
        return [
            'jumlah' => 'float',
        ];
    }
}

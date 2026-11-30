<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SubmitMenu3Request extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'stand_id' => 'required|integer|exists:outlets,id',
            'tanggal' => 'required|date',
            'inventory_items' => 'required|array',
            'inventory_items.*' => 'array',
            'inventory_items.*.ingredient_id' => 'required|integer',
            'inventory_items.*.stok_awal' => 'nullable|numeric|min:0|max:1000000000',
            'inventory_items.*.barang_masuk' => 'nullable|numeric|min:0|max:1000000000',
            'inventory_items.*.barang_terpakai' => 'nullable|numeric|min:0|max:1000000000',
            'inventory_items.*.barang_rusak' => 'nullable|numeric|min:0|max:1000000000',
            'inventory_items.*.stok_akhir' => 'nullable|numeric|min:-1000000000|max:1000000000',
        ];
    }
}

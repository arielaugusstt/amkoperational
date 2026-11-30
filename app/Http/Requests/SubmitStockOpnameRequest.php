<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SubmitStockOpnameRequest extends FormRequest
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
            'opname_items' => 'required|array',
            'opname_items.*.ingredient_id' => 'required|integer',
            'opname_items.*.stok_fisik' => 'required|numeric|min:0|max:1000000000',
            'catatan_spg' => 'nullable|string|max:500',
        ];
    }
}

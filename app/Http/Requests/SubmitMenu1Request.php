<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SubmitMenu1Request extends FormRequest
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
            'spg_list' => 'nullable|array',
            'spg_list.*' => 'integer',
            'nominal_per_kategori' => 'required|array',
            'nominal_per_kategori.*' => 'integer|min:0|max:1000000000',
            'penjualan_tambahan' => 'nullable|array',
            'penjualan_tambahan.*.nama' => 'required_with:penjualan_tambahan|string|max:150',
            'penjualan_tambahan.*.nominal' => 'required_with:penjualan_tambahan|integer|min:0|max:1000000000',
            'total_semua_penjualan' => 'required|integer|min:0|max:1000000000',
            'nominal_qris' => 'required|integer|min:0|max:1000000000',
            'nominal_tunai' => 'required|integer|min:0|max:1000000000',
            'biaya_harian' => 'nullable|array',
            'biaya_harian.*.keterangan' => 'nullable|string|max:150',
            'biaya_harian.*.nama' => 'nullable|string|max:150',
            'biaya_harian.*.nominal' => 'nullable|integer|min:0|max:1000000000',
            'total_biaya' => 'nullable|integer|min:0|max:1000000000',
            'sisa_setoran_tunai' => 'nullable|integer|min:-1000000000|max:1000000000',
            'qty_per_item' => 'nullable|array',
            'qty_per_item.*' => 'integer|min:0|max:1000000000',
            'qris_proof' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
            'qris_proof_base64' => 'nullable|string',
        ];
    }
}

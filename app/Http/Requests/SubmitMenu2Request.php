<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SubmitMenu2Request extends FormRequest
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
            'items_sold' => 'required|array',
            'items_sold.*.menu2_item_id' => 'nullable|integer',
            'items_sold.*.qty' => 'nullable|integer|min:0|max:1000000000',
            'items_sold.*.harga' => 'nullable|integer|min:0|max:1000000000',
            'items_sold.*.subtotal' => 'nullable|integer|min:0|max:1000000000',
            'unregistered_items' => 'nullable|array',
            'unregistered_items.*.keterangan' => 'nullable|string|max:150',
            'unregistered_items.*.qty' => 'nullable|integer|min:0|max:1000000000',
            'unregistered_items.*.nominal' => 'nullable|integer|min:0|max:1000000000',
            'grand_total' => 'required|integer|min:0|max:1000000000',
        ];
    }
}

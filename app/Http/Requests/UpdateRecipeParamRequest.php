<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateRecipeParamRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'param_key' => 'required|string|in:takaran_cup_kecil,takaran_cup_besar,faktor_es,toleransi_audit',
            'param_value' => 'required|numeric|min:0',
        ];
    }
}

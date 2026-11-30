<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'settings' => 'required|array',
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            $allowedKeys = [
                'google_sheets_webhook_url',
            ];

            $settings = $this->input('settings', []);
            foreach (array_keys($settings) as $key) {
                if (! in_array($key, $allowedKeys, true)) {
                    $validator->errors()->add('settings', "Setting key '{$key}' tidak diizinkan.");
                }
            }
        });
    }
}

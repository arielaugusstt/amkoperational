<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class BiYearlyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $year = $this->query('year');

        if (! $this->has('year') || $year === '' || $year === null) {
            $this->merge([
                'year' => (int) date('Y'),
            ]);
        }
    }

    public function rules(): array
    {
        return [
            'year' => ['required', 'integer', 'min:2020', 'max:2100'],
        ];
    }

    public function year(): int
    {
        return (int) $this->validated('year');
    }
}

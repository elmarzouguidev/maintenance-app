<?php

namespace App\Http\Requests\Commercial\Company;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CompanyUpdateFormRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request. City and numbering are NOT NULL
     * columns: an empty field was a 500 (BL-74).
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', Rule::unique('companies')->ignore($this->route('company'), 'uuid')],
            'website' => ['nullable', 'url', Rule::unique('companies')->ignore($this->route('company'), 'uuid')],
            'logo' => ['nullable', 'image', 'mimes:png,jpg'],
            'description' => ['nullable', 'string', 'min:2'],
            'city' => ['required', 'string', 'max:125'],
            'addresse' => ['required', 'string'],
            'telephone' => ['nullable', 'phone:MA', Rule::unique('companies')->ignore($this->route('company'), 'uuid')],
            'email' => ['nullable', 'email', Rule::unique('companies')->ignore($this->route('company'), 'uuid')],
            'rc' => ['nullable', 'numeric', Rule::unique('companies')->ignore($this->route('company'), 'uuid')],
            'ice' => ['required', 'numeric', Rule::unique('companies')->ignore($this->route('company'), 'uuid')],
            'cnss' => ['nullable', 'numeric', Rule::unique('companies')->ignore($this->route('company'), 'uuid')],
            'if' => ['nullable', 'numeric', Rule::unique('companies')->ignore($this->route('company'), 'uuid')],
            'patente' => ['nullable', 'numeric', Rule::unique('companies')->ignore($this->route('company'), 'uuid')],

            'prefix_invoice' => ['required', 'string', 'max:125'],
            'invoice_start_number' => ['required', 'integer', 'min:1'],

            'prefix_invoice_avoir' => ['required', 'string', 'max:125'],
            'invoice_avoir_start_number' => ['required', 'integer', 'min:1'],

            'prefix_estimate' => ['required', 'string', 'max:125'],
            'estimate_start_number' => ['required', 'integer', 'min:1'],

            'prefix_bcommand' => ['required', 'string', 'max:125'],
            'bcommand_start_number' => ['required', 'integer', 'min:1'],

            'prefix_blivraison' => ['required', 'string', 'max:125'],
            'blivraison_start_number' => ['required', 'integer', 'min:1'],
        ];
    }
}

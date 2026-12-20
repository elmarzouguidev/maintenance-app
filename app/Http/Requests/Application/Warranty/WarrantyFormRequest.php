<?php

namespace App\Http\Requests\Application\Warranty;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class WarrantyFormRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * The warranty period is a pair of dates (Y-m-d, as the date pickers submit); a new warranty
     * also names the ticket it covers. Editing never moves a warranty to another ticket.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = [
            'start_at' => ['required', 'date_format:Y-m-d'],
            'end_at' => ['required', 'date_format:Y-m-d', 'after:start_at'],
            'description' => ['nullable', 'string', 'max:2000'],
            'active' => ['sometimes', 'boolean'],
            'notify_admin' => ['sometimes', 'boolean'],
            'notify_client' => ['sometimes', 'boolean'],
        ];

        if ($this->route('warranty') === null) {
            $rules['ticket'] = ['required', 'uuid', Rule::exists('tickets', 'uuid')];
        }

        return $rules;
    }
}

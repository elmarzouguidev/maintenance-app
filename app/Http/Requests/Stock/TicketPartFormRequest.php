<?php

namespace App\Http\Requests\Stock;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * One action on a ticket's required parts. `action` is one of request/reserve/release/consume/
 * return/forget; every action but forget carries a positive quantity. A stock item must exist
 * and be active.
 */
class TicketPartFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $action = (string) $this->input('action');

        return [
            'action' => ['required', Rule::in(['request', 'reserve', 'release', 'consume', 'return', 'forget'])],
            'stock_item_id' => ['required', 'integer', 'exists:stock_items,id'],
            'quantity' => [Rule::requiredIf($action !== 'forget'), 'nullable', 'numeric', 'gt:0', 'max:99999999'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'quantity.required' => 'La quantité est obligatoire pour cette action.',
            'quantity.gt' => 'La quantité doit être supérieure à zéro.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['stock_item_id' => 'article', 'quantity' => 'quantité', 'note' => 'note'];
    }
}

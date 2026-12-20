<?php

namespace App\Http\Requests\Stock;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A manual stock adjustment (increase, decrease or correction). The item comes from the route;
 * quantity is a positive magnitude and direction says in/out. A free-text reason is mandatory so
 * every adjustment is explainable in the ledger.
 */
class StockAdjustmentFormRequest extends FormRequest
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
        return [
            'direction' => ['required', Rule::in(['in', 'out'])],
            'quantity' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'note' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'note.required' => 'Un motif est obligatoire pour tout ajustement de stock.',
            'quantity.gt' => 'La quantité doit être supérieure à zéro.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['note' => 'motif', 'quantity' => 'quantité', 'direction' => 'sens'];
    }
}

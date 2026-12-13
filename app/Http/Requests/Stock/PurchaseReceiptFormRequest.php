<?php

namespace App\Http\Requests\Stock;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A purchase-order receipt: a map of article id => quantity to receive this time. Zero or empty
 * entries are allowed (the service skips them); the amount that can actually be received is
 * clamped to the remaining ordered quantity by PurchaseReceiptService.
 */
class PurchaseReceiptFormRequest extends FormRequest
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
            'quantities' => ['nullable', 'array'],
            'quantities.*' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['quantities' => 'quantités', 'note' => 'note'];
    }
}

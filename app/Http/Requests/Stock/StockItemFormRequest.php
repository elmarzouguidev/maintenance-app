<?php

namespace App\Http\Requests\Stock;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Create / update a stock item. The counters (quantity, reserved_quantity) are never accepted
 * from the form: they only change through stock movements.
 */
class StockItemFormRequest extends FormRequest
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
        $item = $this->route('item');
        $ignoreId = is_object($item) ? $item->id : null;

        return [
            'reference' => ['nullable', 'string', 'max:60', Rule::unique('stock_items', 'reference')->ignore($ignoreId)],
            'barcode' => ['nullable', 'string', 'max:60'],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string'],
            'stock_category_id' => ['nullable', 'integer', 'exists:stock_categories,id'],
            'provider_id' => ['nullable', 'integer', 'exists:providers,id'],
            'unit' => ['required', 'string', 'max:20'],
            'purchase_price' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'active' => ['nullable', 'boolean'],
            'photos' => ['nullable', 'array', 'max:5'],
            'photos.*' => ['file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'reference' => 'référence',
            'name' => 'désignation',
            'unit' => 'unité',
            'purchase_price' => 'prix d’achat',
            'photos' => 'photos',
            'photos.*' => 'photo',
        ];
    }
}

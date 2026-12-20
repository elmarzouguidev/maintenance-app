<?php

declare(strict_types=1);

namespace App\Http\Requests\Commercial\BL;

use Illuminate\Foundation\Http\FormRequest;

class BLDeleteArticleFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'command' => ['required', 'uuid', 'exists:b_livraisons,uuid'],
            'article' => ['required', 'uuid', 'exists:articles,uuid'],
        ];
    }
}

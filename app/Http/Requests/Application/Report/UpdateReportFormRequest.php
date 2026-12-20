<?php

declare(strict_types=1);

namespace App\Http\Requests\Application\Report;

use Illuminate\Foundation\Http\FormRequest;

class UpdateReportFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'report_diagnose' => ['required', 'string'],
            'report_reparation' => ['required', 'string'],
        ];
    }
}

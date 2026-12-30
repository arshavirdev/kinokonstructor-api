<?php

namespace App\Http\Requests;

use App\Http\Requests\Traits\HasContactRules;
use Illuminate\Foundation\Http\FormRequest;

class ResourceRequest extends FormRequest
{
    use HasContactRules;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'title' => 'required|string',
            'short_description' => 'required|string',
            'description' => 'required|string',
            'category' => 'sometimes|nullable|array',
            'category.*' => 'string',
            'region_ids' => 'required|array',
            'region_ids.*' => 'integer|exists:regions,id',
            'parameters' => 'sometimes|nullable|array',
            'company' => 'sometimes|nullable|array',
            'website' => 'sometimes|nullable|string|max:255',
            'address' => 'sometimes|nullable|string|max:1000',
            'phone' => 'sometimes|nullable|string|max:255',
            'images_files' => 'sometimes|nullable|array',
            'files_section' => 'sometimes|nullable|array',
            ...$this->contactRules(),
        ];
    }
}

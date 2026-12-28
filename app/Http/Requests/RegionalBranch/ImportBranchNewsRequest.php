<?php

namespace App\Http\Requests\RegionalBranch;

use Illuminate\Foundation\Http\FormRequest;

class ImportBranchNewsRequest extends FormRequest
{
    public function rules()
    {
        return [
            'title' => 'required|string|max:255',
            'category' => 'sometimes|array',
            'short_description' => 'required|string',
            'description' => 'required|string',
            'source_url' => 'required|url',
            'published_at' => 'required|date',
            // Puts the sent picture, or none, in place of the one the item has.
            'replace_image' => 'sometimes|boolean',
            'image_file' => 'sometimes|file|image|max:2048',
        ];
    }
}

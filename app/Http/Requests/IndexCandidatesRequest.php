<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class IndexCandidatesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:255'],
            'candidate_id' => ['nullable', 'uuid'],
            'status' => ['nullable', 'string', 'max:64'],
            'source' => ['nullable', 'string', 'max:64'],
            'job_post_id' => ['nullable', 'integer'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
            'include_rejected' => ['nullable', 'boolean'],
        ];
    }

    public function getValidated(?string $key = null, mixed $default = null): array
    {
        $validated = parent::getValidated($key, $default);
        
        if ($key === null) {
            $validated['per_page'] = min($validated['per_page'] ?? 20, 100);
        }
        
        return $validated;
    }
}
<?php

namespace App\Modules\HR\Services;

use App\Modules\HR\Models\FormSubmission;
use App\Modules\HR\Models\PersonnelDocument;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PersonnelDocumentService
{
    public function upload(
        FormSubmission $submission,
        User $user,
        string $categoryKey,
        ?string $subitemKey,
        UploadedFile $file
    ): PersonnelDocument {
        $this->validateUpload($submission, $user, $categoryKey, $subitemKey, $file);

        $extension = $file->getClientOriginalExtension() ?: 'bin';
        $uuid = Str::uuid()->toString();
        $disk = Storage::disk('personnel_documents');

        $path = sprintf(
            '%d/%s/%s/%s/%s.%s',
            $user->id,
            $submission->id,
            $categoryKey,
            $subitemKey ?? '_',
            $uuid,
            $extension
        );

        $disk->put($path, file_get_contents($file->getRealPath()));

        $checksum = hash_file('sha256', $file->getRealPath());

        $document = PersonnelDocument::create([
            'submission_id' => $submission->id,
            'user_id' => $user->id,
            'category_key' => $categoryKey,
            'subitem_key' => $subitemKey,
            'original_filename' => $file->getClientOriginalName(),
            'storage_disk' => 'personnel_documents',
            'storage_path' => $path,
            'mime_type' => $file->getClientMimeType(),
            'file_size' => $file->getSize() ?? 0,
            'checksum' => $checksum,
            'version' => 1,
            'is_hr_only' => false,
            'metadata' => null,
        ]);

        return $document->fresh();
    }

    public function list(FormSubmission $submission): array
    {
        return PersonnelDocument::query()
            ->where('submission_id', $submission->id)
            ->orderBy('category_key')
            ->orderBy('subitem_key')
            ->orderBy('version')
            ->get()
            ->toArray();
    }

    public function remove(PersonnelDocument $document): void
    {
        $disk = Storage::disk($document->storage_disk ?: 'personnel_documents');

        if ($disk->exists($document->storage_path)) {
            $disk->delete($document->storage_path);
        }

        $document->delete();
    }

    public function removeByCategory(
        FormSubmission $submission,
        string $categoryKey,
        ?string $subitemKey = null
    ): int {
        $query = PersonnelDocument::query()
            ->where('submission_id', $submission->id)
            ->where('category_key', $categoryKey);

        if ($subitemKey !== null) {
            $query->where('subitem_key', $subitemKey);
        }

        $documents = $query->get();
        $count = 0;

        foreach ($documents as $document) {
            $this->remove($document);
            $count++;
        }

        return $count;
    }

    protected function validateUpload(
        FormSubmission $submission,
        User $user,
        string $categoryKey,
        ?string $subitemKey,
        UploadedFile $file
    ): void {
        $categories = config('req2_categories.categories', []);
        $category = collect($categories)->firstWhere('key', $categoryKey);

        if (! $category) {
            throw ValidationException::withMessages([
                'category_key' => "Unknown category key: {$categoryKey}",
            ]);
        }

        // Check conditional visibility
        if ($category['conditional'] ?? false) {
            $conditionField = $category['condition_field'] ?? null;
            if ($conditionField) {
                $fieldValue = data_get($submission, 'form_data.'.$conditionField);
                if (! $fieldValue) {
                    throw ValidationException::withMessages([
                        'category_key' => "Category {$categoryKey} is conditional and condition not met.",
                    ]);
                }
            }
        }

        // Validate subitem if provided
        if ($subitemKey !== null) {
            $validSubitems = collect($category['subitems'] ?? [])->pluck('key')->toArray();
            if (! in_array($subitemKey, $validSubitems, true)) {
                throw ValidationException::withMessages([
                    'subitem_key' => "Invalid subitem key: {$subitemKey} for category {$categoryKey}",
                ]);
            }
        } elseif (! empty($category['subitems'])) {
            throw ValidationException::withMessages([
                'subitem_key' => "Subitem key required for category {$categoryKey}",
            ]);
        }

        // Validate file
        $mimeTypes = $category['mime_types'] ?? [];
        if (! empty($mimeTypes) && ! in_array($file->getClientMimeType(), $mimeTypes, true)) {
            throw ValidationException::withMessages([
                'file' => "File type {$file->getClientMimeType()} not allowed. Allowed: ".implode(', ', $mimeTypes),
            ]);
        }

        $maxSizeKb = $category['max_size_kb'] ?? 10240;
        if (($file->getSize() / 1024) > $maxSizeKb) {
            throw ValidationException::withMessages([
                'file' => "File size exceeds maximum allowed ({$maxSizeKb} KB).",
            ]);
        }
    }
}
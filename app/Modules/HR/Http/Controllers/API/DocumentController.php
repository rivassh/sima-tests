<?php

namespace App\Modules\HR\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Modules\HR\Models\EmployeeDocument;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Gate;

class DocumentController extends Controller
{
    /**
     * Display a listing of employee documents.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function index(Request $request): JsonResponse
    {
        $query = EmployeeDocument::with('employee');

        if ($request->has('employee_id')) {
            $query->where('employee_id', $request->input('employee_id'));
        }

        if ($request->has('document_type')) {
            $query->where('document_type', $request->input('document_type'));
        }

        if ($request->has('access_level')) {
            $query->where('access_level', $request->input('access_level'));
        }

        if ($request->has('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                  ->orWhere('document_type', 'like', "%{$search}%");
            });
        }

        $documents = $query->paginate($request->input('per_page', 20));

        return response()->json([
            'data' => $documents->items(),
            'meta' => [
                'current_page' => $documents->currentPage(),
                'last_page' => $documents->lastPage(),
                'total' => $documents->total(),
                'per_page' => $documents->perPage(),
            ],
        ]);
    }

    /**
     * Store a newly created document record.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'employee_id' => 'required|exists:users,id',
            'document_type' => 'required|string|in:resume,cover_letter,certificate,license,contract,tax_form,id_document,performance_review,training_record,policy_acknowledgement',
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'file_path' => 'required|string|max:500',
            'file_size' => 'nullable|integer|min:0',
            'mime_type' => 'nullable|string|max:100',
            'is_public' => 'sometimes|boolean',
            'access_level' => 'sometimes|in:public,private,confidential,restricted',
            'expires_at' => 'nullable|date',
        ]);

        $document = EmployeeDocument::create($validated);

        return response()->json([
            'message' => 'Document uploaded successfully.',
            'data' => [
                'id' => $document->id,
                'document_type' => $document->document_type,
                'title' => $document->title,
                'file_path' => $document->file_path,
            ],
        ], 201);
    }

    /**
     * Display the specified document.
     *
     * @param int $id
     * @return JsonResponse
     */
    public function show(int $id): JsonResponse
    {
        $document = EmployeeDocument::with('employee')->find($id);

        if (! $document) {
            return response()->json(['message' => 'Document not found.'], 404);
        }

        // Check access permission
        if (! Gate::allows('documents.view')) {
            return response()->json(['message' => 'Unauthorized.'], 403);
        }

        return response()->json([
            'data' => [
                'id' => $document->id,
                'employee_id' => $document->employee_id,
                'employee_name' => $document->employee->name ?? null,
                'document_type' => $document->document_type,
                'title' => $document->title,
                'description' => $document->description,
                'file_path' => $document->file_path,
                'file_size' => $document->file_size,
                'mime_type' => $document->mime_type,
                'is_public' => $document->is_public,
                'access_level' => $document->access_level,
                'expires_at' => $document->expires_at,
                'created_at' => $document->created_at,
            ],
        ]);
    }

    /**
     * Update the specified document.
     *
     * @param Request $request
     * @param int $id
     * @return JsonResponse
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $document = EmployeeDocument::find($id);

        if (! $document) {
            return response()->json(['message' => 'Document not found.'], 404);
        }

        if (! Gate::allows('documents.edit')) {
            return response()->json(['message' => 'Unauthorized.'], 403);
        }

        $validated = $request->validate([
            'title' => 'sometimes|string|max:255',
            'description' => 'nullable|string',
            'is_public' => 'sometimes|boolean',
            'access_level' => 'sometimes|in:public,private,confidential,restricted',
            'expires_at' => 'nullable|date',
        ]);

        $document->update($validated);

        return response()->json([
            'message' => 'Document updated successfully.',
        ]);
    }

    /**
     * Remove the specified document.
     *
     * @param int $id
     * @return JsonResponse
     */
    public function destroy(int $id): JsonResponse
    {
        $document = EmployeeDocument::find($id);

        if (! $document) {
            return response()->json(['message' => 'Document not found.'], 404);
        }

        if (! Gate::allows('documents.delete')) {
            return response()->json(['message' => 'Unauthorized.'], 403);
        }

        $document->delete();

        return response()->json(['message' => 'Document deleted successfully.']);
    }

    /**
     * Download a document file.
     *
     * @param string $id
     * @return \Symfony\Component\HttpFoundation\BinaryFileResponse|JsonResponse
     */
    public function download(string $id): \Symfony\Component\HttpFoundation\BinaryFileResponse|JsonResponse
    {
        $document = EmployeeDocument::find($id);

        if (! $document) {
            return response()->json(['message' => 'Document not found.'], 404);
        }

        if (! Storage::exists($document->file_path)) {
            return response()->json(['message' => 'File not found on disk.'], 404);
        }

        return Storage::download($document->file_path, $document->title . '.' . pathinfo($document->file_path, PATHINFO_EXTENSION));
    }

    /**
     * Preview a document file (inline).
     *
     * @param string $id
     * @return \Symfony\Component\HttpFoundation\BinaryFileResponse|JsonResponse
     */
    public function preview(string $id): \Symfony\Component\HttpFoundation\BinaryFileResponse|JsonResponse
    {
        $document = EmployeeDocument::find($id);

        if (! $document) {
            return response()->json(['message' => 'Document not found.'], 404);
        }

        if (! Storage::exists($document->file_path)) {
            return response()->json(['message' => 'File not found on disk.'], 404);
        }

        return response()->file(Storage::path($document->file_path));
    }

    /**
     * Search documents with advanced filters.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function search(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'query' => 'sometimes|string|max:500',
            'document_type' => 'sometimes|string',
            'access_level' => 'sometimes|string',
            'from_date' => 'sometimes|date',
            'to_date' => 'sometimes|date',
        ]);

        $query = EmployeeDocument::with('employee');

        if ($request->has('query')) {
            $search = $request->input('query');
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                  ->orWhere('description', 'like', "%{$search}%")
                  ->orWhereHas('employee', fn($e) => $e->where('name', 'like', "%{$search}%"));
            });
        }

        if ($request->has('document_type')) {
            $query->where('document_type', $request->input('document_type'));
        }

        if ($request->has('access_level')) {
            $query->where('access_level', $request->input('access_level'));
        }

        if ($request->has('from_date')) {
            $query->where('created_at', '>=', $request->input('from_date'));
        }

        if ($request->has('to_date')) {
            $query->where('created_at', '<=', $request->input('to_date'));
        }

        $documents = $query->paginate($request->input('per_page', 20));

        return response()->json([
            'data' => $documents->items(),
            'meta' => [
                'current_page' => $documents->currentPage(),
                'last_page' => $documents->lastPage(),
                'total' => $documents->total(),
                'per_page' => $documents->perPage(),
            ],
        ]);
    }
}
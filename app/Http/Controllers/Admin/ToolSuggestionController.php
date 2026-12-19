<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ToolSuggestion;
use Illuminate\Http\JsonResponse;

class ToolSuggestionController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(ToolSuggestion::orderBy('created_at', 'desc')->paginate(50));
    }

    public function approve(int $id): JsonResponse
    {
        $s = ToolSuggestion::findOrFail($id);
        $s->status = 'approved';
        $s->save();

        return response()->json($s);
    }

    public function reject(int $id): JsonResponse
    {
        $s = ToolSuggestion::findOrFail($id);
        $s->status = 'rejected';
        $s->save();

        return response()->json($s);
    }
}

<?php

namespace App\Http\Controllers\RBAC;

use App\Http\Controllers\Controller;
use App\Models\RBAC\AuditLog;
use App\Models\RBAC\User;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class AuditController extends Controller
{
    /**
     * Display audit logs with filtering.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function index(Request $request): JsonResponse
    {
        $query = AuditLog::with('user');

        if ($request->has('action') && $request->input('action') !== '') {
            $query->where('action', $request->input('action'));
        }

        if ($request->has('user_id') && $request->input('user_id') !== '') {
            $query->where('user_id', $request->input('user_id'));
        }

        if ($request->has('from') && $request->input('from') !== '') {
            $query->where('created_at', '>=', $request->input('from'));
        }

        if ($request->has('to') && $request->input('to') !== '') {
            $query->where('created_at', '<=', $request->input('to'));
        }

        $logs = $query->latest()->paginate($request->input('per_page', 20));

        return response()->json([
            'success' => true,
            'logs' => $logs->map(fn($log) => [
                'id' => $log->id,
                'action' => $log->action,
                'model' => $log->target_type,
                'created_at' => $log->created_at->toIso8601String(),
            ]),
            'pagination' => [
                'current_page' => $logs->currentPage(),
                'per_page' => $logs->perPage(),
                'total' => $logs->total(),
                'last_page' => $logs->lastPage(),
            ],
        ]);
    }

    /**
     * Get audit statistics.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function statistics(Request $request): JsonResponse
    {
        $days = $request->input('days', 30);
        $since = now()->subDays($days);

        $stats = AuditLog::where('created_at', '>=', $since)
            ->selectRaw('action, COUNT(*) as count')
            ->groupBy('action')
            ->get();

        $totalLogs = AuditLog::where('created_at', '>=', $since)->count();

        $recentActivity = AuditLog::where('created_at', '>=', $since)
            ->latest()
            ->limit(10)
            ->get()
            ->map(fn($log) => [
                'id' => $log->id,
                'action' => $log->action,
                'model' => $log->target_type,
                'created_at' => $log->created_at->toIso8601String(),
            ]);

        return response()->json([
            'success' => true,
            'stats' => [
                'total_logs' => $totalLogs,
                'actions_breakdown' => $stats->pluck('count', 'action'),
                'recent_activity' => $recentActivity,
            ],
        ]);
    }
}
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
            'data' => $logs->map(fn($log) => [
                'id' => $log->id,
                'action' => $log->action,
                'target_type' => $log->target_type,
                'target_id' => $log->target_id,
                'changes' => $log->changes,
                'ip_address' => $log->ip_address,
                'user' => $log->user ? [
                    'id' => $log->user->id,
                    'name' => $log->user->name,
                    'email' => $log->user->email,
                ] : null,
                'created_at' => $log->created_at->toIso8601String(),
            ]),
            'meta' => [
                'current_page' => $logs->currentPage(),
                'last_page' => $logs->lastPage(),
                'total' => $logs->total(),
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

        $userStats = AuditLog::where('created_at', '>=', $since)
            ->selectRaw('user_id, COUNT(*) as count')
            ->groupBy('user_id')
            ->with('user')
            ->get();

        return response()->json([
            'period_days' => $days,
            'total_events' => AuditLog::where('created_at', '>=', $since)->count(),
            'by_action' => $stats->pluck('count', 'action'),
            'by_user' => $userStats->map(fn($s) => [
                'user_id' => $s->user_id,
                'name' => $s->user?->name ?? 'Unknown',
                'count' => $s->count,
            ]),
        ]);
    }
}
<?php

declare(strict_types=1);

namespace App\Modules\HR\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\JobPost;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class HRKanbanViewController extends Controller
{
    public function show(Request $request, ?JobPost $jobPost = null): View|RedirectResponse
    {
        if (! $this->canAccess($request)) {
            return redirect('/chat');
        }

        return view('hr.kanban', [
            'initialJobPostId' => $jobPost?->id,
        ]);
    }

    private function canAccess(Request $request): bool
    {
        if (config('hr.kanban_auth_bypass', false)) {
            return true;
        }

        $user = $request->user();

        return $user && method_exists($user, 'hasRole') && $user->hasRole('admin');
    }
}

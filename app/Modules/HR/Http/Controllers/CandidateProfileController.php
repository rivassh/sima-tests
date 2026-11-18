<?php

declare(strict_types=1);

namespace App\Modules\HR\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Candidate;
use Illuminate\Contracts\View\View;

/**
 * Server-rendered candidate profile page (پرونده).
 *
 * The kanban cards previously navigated straight to the JSON API
 * (`/api/v1/hr/candidates/{id}`); this controller serves a real HTML profile
 * instead. The JSON endpoint is left intact for programmatic/chat/test use.
 */
class CandidateProfileController extends Controller
{
    public function show(string $id): View
    {
        $candidate = Candidate::with('assessments')->findOrFail($id);

        return view('hr.candidate-profile', [
            'candidate' => $candidate,
            'assessments' => $candidate->assessments,
        ]);
    }
}
<?php

namespace App\Http\Controllers\Moderation;

use App\Http\Controllers\Controller;
use App\Models\ProblemReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Staff mark a tester's problem report as dealt with; it then leaves the
 * moderation page.
 */
class ProblemReportController extends Controller
{
    public function update(Request $request, ProblemReport $problemReport): RedirectResponse
    {
        $problemReport->update([
            'resolved_by' => $request->user()->id,
            'resolved_at' => now(),
        ]);

        return back();
    }
}

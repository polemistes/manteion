<?php

namespace App\Http\Controllers;

use App\Enums\AdminAlert;
use App\Http\Requests\StoreProblemReportRequest;
use App\Models\ProblemReport;
use App\Services\AdminAlerts;
use App\Services\DeviceLabel;
use Illuminate\Http\RedirectResponse;

/**
 * "Report a problem": what a tester says went wrong, with the page they were
 * on and a short device label, for staff on the moderation page.
 */
class ProblemReportController extends Controller
{
    public function store(StoreProblemReportRequest $request): RedirectResponse
    {
        $report = ProblemReport::query()->create([
            'user_id' => $request->user()->id,
            'body' => $request->validated('body'),
            'page_url' => $this->pathOnThisSite($request->validated('page_url')),
            'device' => DeviceLabel::for($request->userAgent()),
        ]);

        AdminAlerts::send(AdminAlert::ProblemReported, $request->user(), [
            'reporter' => $request->user()->name,
            'page' => $report->page_url ?? '–',
            'device' => $report->device,
            'body' => $report->body,
        ], route('moderation.reports.index'));

        return back();
    }

    /**
     * The page the report was sent from, kept as its path and query only
     * (whatever host the browser sent is dropped).
     */
    private function pathOnThisSite(?string $url): ?string
    {
        $parts = $url === null ? false : parse_url($url);

        if ($parts === false) {
            return null;
        }

        $path = '/'.ltrim($parts['path'] ?? '', '/');

        return isset($parts['query']) ? $path.'?'.$parts['query'] : $path;
    }
}

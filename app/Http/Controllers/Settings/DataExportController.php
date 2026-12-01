<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Services\PersonalDataExport;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * "Download my data": a zip of everything kept about the signed-in person
 * (see PersonalDataExport), built on request and removed once sent.
 */
class DataExportController extends Controller
{
    public function __invoke(Request $request): BinaryFileResponse
    {
        $user = $request->user();
        $path = (new PersonalDataExport($user))->writeZip();

        return response()
            ->download($path, "manteion-{$user->username}-".now()->format('Y-m-d').'.zip', [
                'Content-Type' => 'application/zip',
            ])
            ->deleteFileAfterSend();
    }
}

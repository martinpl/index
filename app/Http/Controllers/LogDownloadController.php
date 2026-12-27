<?php

namespace App\Http\Controllers;

use App\Support\LogReader;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Downloads a whole log file, streamed from the disk, as the logs in the dashboard list only the end of a large one.
 */
class LogDownloadController extends Controller
{
    public function __invoke(Request $request, LogReader $reader, string $file): BinaryFileResponse
    {
        abort_unless($request->user()->canManageLogs(), 403);

        $log = $reader->files()->get($file) ?? abort(404);

        return response()->download($log->getPathname(), $file, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}

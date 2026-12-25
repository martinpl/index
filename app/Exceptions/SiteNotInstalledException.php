<?php

namespace App\Exceptions;

use App\Http\Controllers\InstallController;
use Exception;
use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SiteNotInstalledException extends Exception implements ShouldntReport
{
    /**
     * Respond with the installer. Thrown while the app boots, so neither routes nor middleware are involved,
     * which need the application key and the database.
     */
    public function render(Request $request): Response
    {
        if ($request->path() !== '/') {
            return redirect(url('/'));
        }

        return app()->call(InstallController::class);
    }
}

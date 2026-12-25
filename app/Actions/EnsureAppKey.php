<?php

namespace App\Actions;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;

class EnsureAppKey
{
    /**
     * Generate the application key when none is set, creating the environment file from the example when it's missing.
     *
     * @return bool Whether the environment file was created.
     */
    public function __invoke(): bool
    {
        if (config('app.key')) {
            return false;
        }

        $environmentFile = app()->environmentFilePath();
        $isMissing = ! File::exists($environmentFile);
        if ($isMissing) {
            File::copy(base_path('.env.example'), $environmentFile);
        }

        Artisan::call('key:generate');

        return $isMissing;
    }

    /**
     * Whether the key is set, or can be written to the environment file.
     */
    public function isPossible(): bool
    {
        $environmentFile = app()->environmentFilePath();

        return config('app.key') || File::isWritable(File::exists($environmentFile) ? $environmentFile : dirname($environmentFile));
    }
}

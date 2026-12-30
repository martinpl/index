<?php

namespace Tests\Concerns;

use Illuminate\Foundation\Application;

/**
 * For tests that add packages to, or delete them from, the `plugins` and `themes` directories, or list the installed ones.
 * Parallel processes share these directories, so such tests hold a lock from before the app boots, as it reads the installed
 * packages then, until they have cleaned up, running one at a time. The lock goes away with the process when it crashes.
 */
trait ChangesPackages
{
    /**
     * @var resource|null
     */
    private $packagesLock = null;

    public function createApplication(): Application
    {
        if ($this->packagesLock === null) {
            $directory = dirname(__DIR__, 2).'/storage/framework/testing';

            if (! is_dir($directory)) {
                @mkdir($directory, recursive: true);
            }

            $this->packagesLock = fopen("$directory/packages.lock", 'ce');
            flock($this->packagesLock, LOCK_EX);
        }

        return parent::createApplication();
    }

    protected function tearDownChangesPackages(): void
    {
        fclose($this->packagesLock);
        $this->packagesLock = null;
    }
}

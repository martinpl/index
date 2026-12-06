<?php

namespace App\Console\Commands;

use App\Models\FileUsage;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('file:scan-usages')]
#[Description('Scans entries and settings for where the files of the file library are used, like after activating a plugin whose fields choose files')]
class FileScanUsagesCommand extends Command
{
    public function handle(): int
    {
        $count = FileUsage::rebuild();

        $this->info("Recorded $count file usages.");

        return self::SUCCESS;
    }
}

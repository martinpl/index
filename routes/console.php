<?php

use App\Facades\SiteHealth;
use App\Models\DatabaseNotification;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('model:prune', ['--model' => DatabaseNotification::class])->weekly();

Schedule::call(fn () => SiteHealth::notifyNewIssues())->weekly()->name('Check site health');

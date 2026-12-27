<?php

use App\Http\Controllers\EntryPageController;
use App\Http\Controllers\FeedController;
use App\Http\Controllers\IndexController;
use App\Http\Controllers\LogDownloadController;
use Illuminate\Support\Facades\Route;

Route::get('{path}', FeedController::class)->where('path', '.+\.rss')->name('feed')->fallback();
Route::get('{path?}', IndexController::class)->where('path', '.*')->fallback();

Route::prefix('dashboard')->name('dashboard.')->middleware(['auth', 'verified'])->group(function () {
    Route::view('', 'pages::dashboard.home')->name('home');
    Route::get('entries/{type}', [EntryPageController::class, 'listing'])->name('entries');
    Route::get('entries/{type}/create', [EntryPageController::class, 'editor'])->name('entries.create');
    Route::get('entries/{type}/{entry}', [EntryPageController::class, 'editor'])->whereNumber('entry')->name('entries.edit');
    Route::livewire('terms/{type}', 'pages::dashboard.terms')->name('terms');
    Route::livewire('themes', 'pages::dashboard.themes')->name('themes');
    Route::livewire('plugins', 'pages::dashboard.plugins')->name('plugins');
    Route::livewire('plugins/create', 'pages::dashboard.plugins')->name('plugins.create');
    Route::livewire('users', 'pages::dashboard.users')->name('users');
    Route::livewire('users/create', 'pages::dashboard.user')->name('users.create');
    Route::livewire('users/{user}', 'pages::dashboard.user')->whereNumber('user')->name('users.edit');
    Route::livewire('health', 'pages::dashboard.health')->name('health');
    Route::livewire('jobs', 'pages::dashboard.jobs')->name('jobs');
    Route::livewire('schedule', 'pages::dashboard.schedule')->name('schedule');
    Route::livewire('logs', 'pages::dashboard.logs')->name('logs');
    Route::get('logs/{file}/download', LogDownloadController::class)->name('logs.download');
    Route::livewire('settings/{page}', 'pages::dashboard.settings')->name('settings');
    Route::livewire('sites', 'pages::dashboard.sites')->name('sites');
    Route::livewire('sites/create', 'pages::dashboard.site')->name('sites.create');
    Route::livewire('sites/{site}', 'pages::dashboard.site')->whereNumber('site')->name('sites.edit');
});

require __DIR__.'/settings.php';

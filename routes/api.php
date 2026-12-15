<?php

use App\Entries\File;
use App\Entries\Menu;
use App\Http\Controllers\Api\EntryController;
use App\Http\Controllers\Api\FileController;
use App\Http\Controllers\Api\MenuController;
use App\Http\Controllers\Api\TermController;
use App\Http\Resources\UserResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::name('api.')->middleware('auth:sanctum')->group(function () {
    Route::get('user', fn (Request $request) => new UserResource($request->user()))->name('user');

    // Files, added from uploads, and menus, made of items, are written by routes of their own, matched before those of the other
    // entry types.
    Route::post('entries/'.File::$type, [FileController::class, 'store'])->name('files.store');
    Route::patch('entries/'.File::$type.'/{file}', [FileController::class, 'update'])->whereNumber('file')->name('files.update');
    Route::post('entries/'.Menu::$type, [MenuController::class, 'store'])->name('menus.store');
    Route::patch('entries/'.Menu::$type.'/{menu}', [MenuController::class, 'update'])->whereNumber('menu')->name('menus.update');
    Route::delete('entries/'.Menu::$type.'/{menu}', [MenuController::class, 'destroy'])->whereNumber('menu')->name('menus.destroy');

    Route::get('entries/{type}', [EntryController::class, 'index'])->name('entries.index');
    Route::post('entries/{type}', [EntryController::class, 'store'])->name('entries.store');
    Route::get('entries/{type}/{entry}', [EntryController::class, 'show'])->whereNumber('entry')->name('entries.show');
    Route::patch('entries/{type}/{entry}', [EntryController::class, 'update'])->whereNumber('entry')->name('entries.update');
    Route::delete('entries/{type}/{entry}', [EntryController::class, 'destroy'])->whereNumber('entry')->name('entries.destroy');

    Route::get('terms/{type}', [TermController::class, 'index'])->name('terms.index');
    Route::post('terms/{type}', [TermController::class, 'store'])->name('terms.store');
    Route::get('terms/{type}/{term}', [TermController::class, 'show'])->whereNumber('term')->name('terms.show');
    Route::patch('terms/{type}/{term}', [TermController::class, 'update'])->whereNumber('term')->name('terms.update');
    Route::delete('terms/{type}/{term}', [TermController::class, 'destroy'])->whereNumber('term')->name('terms.destroy');
});

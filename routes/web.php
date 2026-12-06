<?php

use App\Http\Controllers\PlayController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'home')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/profile', fn () => view('profile', ['user' => auth()->user()]))->name('profile');
});

// Play API (PLAN.md §5). Guests may play too; CSRF stays on (send X-CSRF-TOKEN).
Route::prefix('api/play')->name('play.')->group(function () {
    Route::post('start', [PlayController::class, 'start'])->middleware('throttle:play-start')->name('start');
    Route::post('submit', [PlayController::class, 'submit'])->middleware('throttle:play-submit')->name('submit');
});

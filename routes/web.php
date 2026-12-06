<?php

use Illuminate\Support\Facades\Route;

Route::view('/', 'home')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/profile', fn () => view('profile', ['user' => auth()->user()]))->name('profile');
});

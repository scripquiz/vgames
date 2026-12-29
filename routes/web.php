<?php

use App\Http\Controllers\ContactController;
use App\Http\Controllers\FeedbackController;
use App\Http\Controllers\GameController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InboxController;
use App\Http\Controllers\LeaderboardController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\PlayController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\QuizClashController;
use App\Http\Controllers\VerifyEmailController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');

Route::get('/quiz-clash', [QuizClashController::class, 'show'])->name('quiz-clash.show');
Route::middleware('auth')->prefix('quiz-clash')->name('quiz-clash.')->group(function () {
    Route::get('state', [QuizClashController::class, 'state'])->middleware('throttle:quiz-clash-state')->name('state');
    Route::post('join', [QuizClashController::class, 'join'])->middleware('throttle:quiz-clash-join')->name('join');
    Route::post('answer', [QuizClashController::class, 'answer'])->middleware('throttle:quiz-clash-answer')->name('answer');
    Route::post('leave', [QuizClashController::class, 'leave'])->middleware('throttle:quiz-clash-leave')->name('leave');
});

Route::get('/play/{game:slug}', [GameController::class, 'show'])->name('games.show');

Route::get('/leaderboards', [LeaderboardController::class, 'index'])->name('leaderboards.index');
Route::get('/leaderboards/{game:slug}', [LeaderboardController::class, 'show'])->name('leaderboards.show');

Route::post('/feedback', [FeedbackController::class, 'store'])->middleware('throttle:feedback')->name('feedback.store');

Route::get('/rules', [PageController::class, 'rules'])->name('pages.rules');
Route::view('/privacy', 'pages.privacy')->name('pages.privacy');
Route::view('/terms', 'pages.terms')->name('pages.terms');
Route::get('/contact', [ContactController::class, 'create'])->name('contact.create');
Route::post('/contact', [ContactController::class, 'store'])->middleware('throttle:feedback')->name('contact.store');

Route::get('/email/confirm/{id}/{hash}', VerifyEmailController::class)
    ->middleware(['signed', 'throttle:6,1'])
    ->name('verification.confirm');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/profile', [ProfileController::class, 'show'])->name('profile');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('/inbox', [InboxController::class, 'index'])->name('inbox.index');
    Route::get('/inbox/{receipt}', [InboxController::class, 'show'])->name('inbox.show');
    Route::post('/inbox/{receipt}/acknowledge', [InboxController::class, 'acknowledge'])->name('inbox.acknowledge');
});

// Play API (PLAN.md §5). Logged-in players only (practice never calls it); CSRF stays on (send X-CSRF-TOKEN).
Route::middleware('auth')->prefix('api/play')->name('play.')->group(function () {
    Route::post('start', [PlayController::class, 'start'])->middleware('throttle:play-start')->name('start');
    Route::post('questions', [PlayController::class, 'questions'])->middleware('throttle:play-submit')->name('questions');
    Route::post('guess', [PlayController::class, 'guess'])->middleware('throttle:play-submit')->name('guess');
    Route::post('submit', [PlayController::class, 'submit'])->middleware('throttle:play-submit')->name('submit');
});

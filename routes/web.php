<?php

use App\Http\Controllers\DailyChallengeController;
use App\Http\Controllers\DailyChallengeDaysController;
use App\Http\Controllers\DailyChallengeStateController;
use App\Http\Controllers\InfiniteController;
use App\Http\Controllers\SongSearchController;
use App\Models\DailyChallenge;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');
Route::get('/play/dias', DailyChallengeDaysController::class)->name('days');
Route::get('/play/animes/dias', DailyChallengeDaysController::class)->defaults('category', 'animes')->name('days.animes');
Route::get('/play/games/dias', DailyChallengeDaysController::class)->defaults('category', 'games')->name('days.games');
Route::get('/play/estatisticas/dias', fn () => response()->json([
    'days' => DailyChallenge::released(DailyChallenge::GENERAL),
]))->name('stats.days');
Route::get('/play/infinito', [InfiniteController::class, 'show'])->name('infinite');
Route::get('/play/animes/infinito', [InfiniteController::class, 'show'])->defaults('category', 'animes')->name('infinite.animes');
Route::get('/play/games/infinito', [InfiniteController::class, 'show'])->defaults('category', 'games')->name('infinite.games');
Route::get('/infinite/next', [InfiniteController::class, 'next'])->name('infinite.next');
Route::get('/infinite/state', [InfiniteController::class, 'state'])->name('infinite.state');
Route::get('/play/games', DailyChallengeController::class)->defaults('category', 'games')->name('daily-challenge.games');
Route::get('/play/animes', DailyChallengeController::class)->defaults('category', 'animes')->name('daily-challenge.animes');
Route::get('/play/{dailyChallenge?}', DailyChallengeController::class)->name('daily-challenge');
Route::get('/play/{dailyChallenge}/state', DailyChallengeStateController::class)->name('daily-challenge.state');
Route::get('/songs/search', SongSearchController::class)->name('songs.search');

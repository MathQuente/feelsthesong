<?php

use App\Http\Controllers\DailyChallengeController;
use App\Http\Controllers\DailyChallengeStateController;
use App\Http\Controllers\SongSearchController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');
Route::get('/play/animes', DailyChallengeController::class)->defaults('category', 'animes')->name('daily-challenge.animes');
Route::get('/play/{dailyChallenge?}', DailyChallengeController::class)->name('daily-challenge');
Route::get('/play/{dailyChallenge}/state', DailyChallengeStateController::class)->name('daily-challenge.state');
Route::get('/songs/search', SongSearchController::class)->name('songs.search');

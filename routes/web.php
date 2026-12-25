<?php

use App\Http\Controllers\DailyChallengeController;
use App\Http\Controllers\DailyChallengeDaysController;
use App\Http\Controllers\DailyChallengeResultController;
use App\Http\Controllers\DailyChallengeStateController;
use App\Http\Controllers\InfiniteController;
use App\Http\Controllers\RoomController;
use App\Http\Controllers\SongMediaController;
use App\Http\Controllers\SongRequestController;
use App\Http\Controllers\SongSearchController;
use App\Http\Controllers\StatsDaysController;
use App\Models\DailyChallenge;
use App\Models\Song;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// No session: audio and pictures need none, and a cookie would keep caches from holding them.
Route::get(Song::AUDIO_PATH.'{token}', [SongMediaController::class, 'audio'])->where('token', '[A-Za-z0-9]{40}')->withoutMiddleware('web');
Route::get(Song::COVER_PATH.'{token}', [SongMediaController::class, 'cover'])->where('token', '[A-Za-z0-9]{40}')->withoutMiddleware('web');

Route::get('/', fn () => Inertia::render('Welcome', [
    'challengeCount' => DailyChallenge::where('category', DailyChallenge::GENERAL)->whereDate('date', '<=', today())->count(),
]))->name('home');
Route::get('/play/dias', DailyChallengeDaysController::class)->name('days');
Route::get('/play/animes/dias', DailyChallengeDaysController::class)->defaults('category', 'animes')->name('days.animes');
Route::get('/play/games/dias', DailyChallengeDaysController::class)->defaults('category', 'games')->name('days.games');
Route::get('/play/estatisticas/dias', StatsDaysController::class)->name('stats.days');
Route::get('/play/animes/estatisticas/dias', StatsDaysController::class)->defaults('category', 'animes')->name('stats.days.animes');
Route::get('/play/games/estatisticas/dias', StatsDaysController::class)->defaults('category', 'games')->name('stats.days.games');
Route::get('/play/infinito', [InfiniteController::class, 'show'])->name('infinite');
Route::get('/play/animes/infinito', [InfiniteController::class, 'show'])->defaults('category', 'animes')->name('infinite.animes');
Route::get('/play/games/infinito', [InfiniteController::class, 'show'])->defaults('category', 'games')->name('infinite.games');
Route::get('/infinite/next', [InfiniteController::class, 'next'])->middleware('throttle:infinite-next')->name('infinite.next');
Route::get('/infinite/state', [InfiniteController::class, 'state'])->middleware('throttle:judge')->name('infinite.state');
// No zero and no overflow: the number is an offset into the days of a theme.
$dayNumber = '[1-9]\d{0,5}';
Route::get('/play/games/{number?}', DailyChallengeController::class)->defaults('category', 'games')->where('number', $dayNumber)->name('daily-challenge.games');
Route::get('/play/animes/{number?}', DailyChallengeController::class)->defaults('category', 'animes')->where('number', $dayNumber)->name('daily-challenge.animes');
Route::get('/play/{number?}', DailyChallengeController::class)->where('number', $dayNumber)->name('daily-challenge');
Route::get('/play/{dailyChallenge}/state', DailyChallengeStateController::class)->middleware('throttle:judge')->name('daily-challenge.state');
Route::post('/play/{dailyChallenge}/result', DailyChallengeResultController::class)->middleware('throttle:result')->name('daily-challenge.result');
Route::get('/songs/search', SongSearchController::class)->middleware('throttle:search')->name('songs.search');

Route::get('/pedidos', [SongRequestController::class, 'create'])->name('requests');
Route::post('/pedidos', [SongRequestController::class, 'store'])->middleware('throttle:song-request')->name('requests.store');

Route::get('/salas', [RoomController::class, 'index'])->middleware('throttle:rooms-list')->name('rooms');
Route::post('/salas', [RoomController::class, 'store'])->middleware('throttle:10,1,rooms-create')->name('rooms.store');
Route::prefix('/salas/{code}')->where(['code' => '[A-Za-z0-9]{6}'])->group(function () {
    Route::get('/', [RoomController::class, 'show'])->middleware('throttle:60,1,rooms-show')->name('rooms.show');
    // High enough for eight players behind one address, low enough to make guessing codes useless.
    Route::get('/estado', [RoomController::class, 'state'])->middleware('throttle:600,1,rooms-state')->name('rooms.state');
    Route::post('/entrar', [RoomController::class, 'join'])->middleware('throttle:30,1,rooms-join')->name('rooms.join');
    Route::post('/configurar', [RoomController::class, 'settings'])->middleware('throttle:rooms-action')->name('rooms.settings');
    Route::post('/iniciar', [RoomController::class, 'start'])->middleware('throttle:rooms-action')->name('rooms.start');
    // Six guesses a round for eight players behind one address fit in this.
    Route::post('/palpite', [RoomController::class, 'guess'])->middleware('throttle:120,1,rooms-guess')->name('rooms.guess');
    Route::post('/sair', [RoomController::class, 'leave'])->middleware('throttle:rooms-action')->name('rooms.leave');
    Route::post('/remover', [RoomController::class, 'kick'])->middleware('throttle:rooms-action')->name('rooms.kick');
    Route::post('/revanche', [RoomController::class, 'rematch'])->middleware('throttle:rooms-action')->name('rooms.rematch');
});

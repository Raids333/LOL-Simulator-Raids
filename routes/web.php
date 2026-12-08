<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\PlayerController;
use App\Http\Controllers\SimulationController;
use App\Http\Controllers\StatisticsController;
use App\Http\Controllers\TeamController;
use Illuminate\Support\Facades\Route;

Route::get('/login', [AuthController::class, 'showLogin'])->name('login')->middleware('guest');
Route::post('/login', [AuthController::class, 'login'])->name('login.post')->middleware('guest');
Route::get('/register', [AuthController::class, 'showRegister'])->name('register')->middleware('guest');
Route::post('/register', [AuthController::class, 'register'])->name('register.post')->middleware('guest');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout')->middleware('auth');

Route::get('/', [SimulationController::class, 'index'])->name('home');
Route::get('/simulations/{simulation}/regional', [SimulationController::class, 'regional'])->name('simulations.regional');
Route::get('/simulations/{simulation}/international', [SimulationController::class, 'international'])->name('simulations.international');
Route::get('/simulations/{simulation}/matches', [SimulationController::class, 'matches'])->name('simulations.matches');

Route::get('/teams', [TeamController::class, 'index'])->name('teams.index');
Route::get('/compare', [TeamController::class, 'compare'])->name('teams.compare');
Route::get('/players', [PlayerController::class, 'index'])->name('players.index');

Route::get('/statistics', [StatisticsController::class, 'index'])->name('statistics.index');
Route::get('/statistics/monte-carlo/{run}/status', [StatisticsController::class, 'monteCarloStatus'])->name('statistics.monte-carlo.status');

Route::middleware(['auth', 'admin'])->group(function () {
    Route::post('/simulations', [SimulationController::class, 'store'])->name('simulations.store');
    Route::post('/simulations/{simulation}/step', [SimulationController::class, 'step'])->name('simulations.step');
    Route::delete('/simulations/{simulation}', [SimulationController::class, 'destroy'])->name('simulations.destroy');

    Route::patch('/teams/{team}/rating', [TeamController::class, 'updateRating'])->name('teams.update-rating');

    Route::post('/players', [PlayerController::class, 'store'])->name('players.store');
    Route::patch('/players/{player}', [PlayerController::class, 'update'])->name('players.update');
    Route::delete('/players/{player}', [PlayerController::class, 'destroy'])->name('players.destroy');

    Route::post('/statistics/monte-carlo', [StatisticsController::class, 'runMonteCarlo'])->name('statistics.monte-carlo');
});

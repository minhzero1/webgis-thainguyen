<?php

use App\Http\Controllers\Api\EnvironmentController;
use Illuminate\Support\Facades\Route;

Route::get('/locations', [EnvironmentController::class, 'locations']);
Route::get('/environment/latest', [EnvironmentController::class, 'latest']);
Route::get('/environment', [EnvironmentController::class, 'byDate']);
Route::get('/environment/history', [EnvironmentController::class, 'history']);
Route::get('/query/point', [EnvironmentController::class, 'queryPoint']);
Route::get('/query/history', [EnvironmentController::class, 'queryHistory']);
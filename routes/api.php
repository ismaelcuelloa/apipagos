<?php

use App\Http\Controllers\WompiEventsController;
use Illuminate\Support\Facades\Route;

// Salud del API
Route::get('/health', [WompiEventsController::class, 'health']);
Route::get('/test', [WompiEventsController::class, 'test']);

// Webhook central de Wompi - configura esta URL en dashboard.wompi.co
Route::post('/wompi/webhook', [WompiEventsController::class, 'webhook']);
Route::get('/wompi/test', [WompiEventsController::class, 'test']);

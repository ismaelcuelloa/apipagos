<?php

use App\Http\Controllers\WompiEventsController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return response()->json([
        'api' => 'api.guiasysimulacros.com',
        'message' => 'API de eventos Wompi',
        'wompi_webhook' => 'POST https://api.guiasysimulacros.com/api/wompi/webhook',
        'health' => 'GET https://api.guiasysimulacros.com/api/health',
        'docs' => 'Configura en Wompi Dashboard: https://api.guiasysimulacros.com/api/wompi/webhook',
    ]);
});

// Rutas web también para compatibilidad (Wompi puede llamar sin /api)
Route::post('/wompi/webhook', [WompiEventsController::class, 'webhook']);
Route::get('/wompi/test', [WompiEventsController::class, 'test']);
Route::get('/health', [WompiEventsController::class, 'health']);

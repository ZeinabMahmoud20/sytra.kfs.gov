<?php

use App\Http\Controllers\Api\V1\CityController;
use App\Http\Controllers\Api\V1\ReportingTypeController;
use App\Http\Controllers\Api\V1\VillageController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::prefix('v1')->group(function () {

    Route::get('reporting-types', [ReportingTypeController::class, 'index'])
        ->middleware('throttle:60,1');

    Route::get('cities', [CityController::class, 'index'])
        ->middleware('throttle:60,1');

    Route::get('villages', [VillageController::class, 'index'])
        ->middleware('throttle:60,1');
});
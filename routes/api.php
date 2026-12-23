<?php

use App\Http\Controllers\Ai\AiSearchController;
use App\Http\Controllers\Api\CompanyBrandSyncController;
use Illuminate\Support\Facades\Route;

Route::post('/company-brand', [CompanyBrandSyncController::class, 'store'])
    ->name('api.company-brand.store');

Route::middleware('auth:web')->group(function () {
    Route::get('/ai/search', AiSearchController::class)->name('api.ai.search');
    Route::post('/ai/chat', \App\Http\Controllers\Ai\AiChatController::class)->name('api.ai.chat');
});

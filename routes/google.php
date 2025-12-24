<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\GoogleAuthController;
use App\Http\Controllers\GoogleOAuthController;

Route::middleware(['auth'])->group(function () {

    // PROJECT DRIVE
    Route::get('/google/project/{project}/authorize', [GoogleAuthController::class, 'authorizeProject'])
        ->name('google.project.authorize');
    Route::get('/google/project/{project}/callback', [GoogleAuthController::class, 'projectCallback'])
        ->name('google.project.callback');

    // TENDER DRIVE
    Route::get('/google/tender/{tender}/authorize', [GoogleAuthController::class, 'authorizeTender'])
        ->name('google.tender.authorize');
    Route::get('/google/tender/{tender}/callback', [GoogleAuthController::class, 'tenderCallback'])
        ->name('google.tender.callback');

    // USER MAIL / Gmail
    Route::get('/google/redirect-user', [GoogleOAuthController::class, 'redirect'])
        ->name('google.mail.authorize');
    Route::get('/google/callback-user', [GoogleOAuthController::class, 'callback'])
        ->name('google.mail.callback');
});

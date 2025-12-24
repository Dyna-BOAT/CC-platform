<?php

use App\Http\Controllers\Admin\UserRoleController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\GoogleAuthController;
use App\Http\Controllers\GoogleOAuthController;

/*
|--------------------------------------------------------------------------
| GOOGLE OAUTH (PROJECT & TENDER DRIVE)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth'])->group(function () {

    // PROJECT DRIVE
    Route::get(
        '/google/project/{project}/authorize',
        [GoogleAuthController::class, 'authorizeProject']
    )->name('project.authorize');

    Route::get(
        '/google/project/{project}/callback',
        [GoogleAuthController::class, 'projectCallback']
    )->name('google.project.callback');

    Route::get(
        '/google/auth/{project}', 
        [GoogleAuthController::class, 'redirect']
    )->name('google.auth');
    // TENDER DRIVE
    Route::get(
        '/google/tender/{tender}/authorize',
        [GoogleAuthController::class, 'authorizeTender']
    )->name('google.tender.authorize');

    Route::get(
        '/google/tender/{tender}/callback',
        [GoogleAuthController::class, 'tenderCallback']
    )->name('google.tender.callback');
});

/*
|--------------------------------------------------------------------------
| GOOGLE OAUTH (USER MAIL / Gmail)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth'])->group(function () {
    Route::get('/google/redirect-user', [GoogleOAuthController::class, 'redirect'])
        ->name('google.redirectUser'); // Pokreće auth flow za Gmail korisnika

    Route::get('/google/callback-user', [GoogleOAuthController::class, 'callback'])
        ->name('google.callbackUser'); // Callback za Gmail korisnika

    Route::get('/admin/users/', [UserRoleController::class, 'index'])
        ->middleware(['auth', 'verified'])
        ->name('admin.users.index');
    // Route::get(
    //     '/google/mail/authorize',
    //     [GoogleOAuthController::class, 'redirect']
    // )->name('google.mail.authorize');

    // Route::get(
    //     '/google/mail/callback',
    //     [GoogleOAuthController::class, 'callback']
    // )->name('google.mail.callback');
});
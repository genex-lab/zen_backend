<?php

use App\Http\Controllers\RegistrationController;
use Illuminate\Support\Facades\Route;

Route::controller(RegistrationController::class)->name('registration.')->group(function () {
    $steps = function () {
        Route::get('/', 'show')->name('show');
        Route::post('/code', 'sendCode')->middleware('throttle:10,1,registration-code')->block(30)->name('code');
        Route::post('/verify', 'verify')->middleware('throttle:30,1,registration-verify')->block()->name('verify');
        Route::post('/', 'store')->block()->name('complete');
    };

    Route::prefix('register')->group($steps);
    Route::prefix('api/register')->name('site.')->group($steps);
    Route::get('/register/pending', 'pending')->block()->name('pending');
});

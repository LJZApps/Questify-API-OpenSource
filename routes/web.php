<?php

use App\Http\Controllers\Auth\PasswordResetPageController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('Home', [
        'privacyUrl' => route('legal.privacy'),
        'imprintUrl' => route('legal.imprint'),
        'downloadUrl' => 'https://play.google.com/store/apps/details?id=de.ljz.questify',
        'supportEmail' => config('mail.support.address'),
    ]);
})->name('home');

Route::get('/privacy', function () {
    return Inertia::render('Legal/Privacy', [
        'homeUrl' => route('home'),
        'imprintUrl' => route('legal.imprint'),
        'supportEmail' => config('mail.support.address'),
    ]);
})->name('legal.privacy');

Route::get('/imprint', function () {
    return Inertia::render('Legal/Imprint', [
        'homeUrl' => route('home'),
        'privacyUrl' => route('legal.privacy'),
        'supportEmail' => config('mail.support.address'),
    ]);
})->name('legal.imprint');

Route::get('/changelog', function () {
    return Inertia::render('Changelog');
})->name('changelog');

Route::get('/reset-password', [PasswordResetPageController::class, 'show'])->name('password.reset');
Route::post('/reset-password', [PasswordResetPageController::class, 'update'])->name('password.reset.submit');
Route::get('/reset-password/success', [PasswordResetPageController::class, 'success'])->name('password.reset.success');

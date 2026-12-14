<?php

declare(strict_types=1);

use App\Http\Controllers\Auth\SocialController;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Route;

Route::get('/', fn (): View => view('welcome'));

Route::get('auth/{provider}', [SocialController::class, 'redirect'])->name('auth.redirect');
Route::get('auth/{provider}/callback', [SocialController::class, 'callback'])
    ->name('auth.callback')
    ->middleware('throttle:social');

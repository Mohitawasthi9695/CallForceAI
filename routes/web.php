<?php

use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/payment/success', function (): RedirectResponse {
    return redirect()->away(rtrim((string) config('services.frontend_url'), '/').'/payment/success');
})->name('payment.success');

Route::get('/payment/cancel', function (): RedirectResponse {
    return redirect()->away(rtrim((string) config('services.frontend_url'), '/').'/payment/cancel');
})->name('payment.cancel');

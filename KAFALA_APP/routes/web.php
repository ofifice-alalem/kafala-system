<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Auth::check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
})->name('home');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->name('login.store');
});

Route::middleware(['auth', 'active'])->group(function () {
    Route::get('/dashboard', function () {
        return Inertia::render('Dashboard/Index');
    })->name('dashboard');

    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

    // Admin routes (RBAC-protected in S4; full Inertia pages delivered in S6)
    Route::middleware('role:system_admin')->group(function () {
        Route::get('/users', fn () => response()->json(['status' => 'ok']))->name('users.index');
        Route::get('/roles', fn () => response()->json(['status' => 'ok']))->name('roles.index');
        Route::get('/settings', fn () => response()->json(['status' => 'ok']))->name('settings.index');
        Route::get('/audit-logs', fn () => response()->json(['status' => 'ok']))->name('audit-logs.index');
    });
});

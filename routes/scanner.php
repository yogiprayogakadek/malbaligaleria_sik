<?php

use App\Http\Controllers\ScannerController;
use App\Http\Controllers\ScannerGateController;
use App\Http\Controllers\ScannerOfficerSessionController;
use App\Http\Controllers\ScannerPermitDownloadController;
use Illuminate\Support\Facades\Route;

Route::get('/scanner', [ScannerController::class, 'index'])->name('scanner.index');
Route::get('/scanner/verify', [ScannerController::class, 'verify'])
    ->middleware('throttle:30,1')
    ->name('scanner.verify');
Route::post('/scanner/gate-events', [ScannerGateController::class, 'store'])
    ->middleware('throttle:20,1')
    ->name('scanner.gate-events.store');
Route::get('/scanner/gate-events/{securityGateEvent}/evidence', [ScannerGateController::class, 'evidence'])
    ->middleware(['signed', 'throttle:30,1'])
    ->name('scanner.gate-events.evidence');
Route::get('/scanner/permits/loading/{permit}/letter', [ScannerPermitDownloadController::class, 'loading'])
    ->middleware(['signed', 'throttle:20,1'])
    ->name('scanner.permits.loading.letter');
Route::get('/scanner/permits/work/{permit}/letter', [ScannerPermitDownloadController::class, 'work'])
    ->middleware(['signed', 'throttle:20,1'])
    ->name('scanner.permits.work.letter');
Route::get('/scanner/permits/{type}/{permitId}/identity', [ScannerPermitDownloadController::class, 'identity'])
    ->whereIn('type', ['loading', 'work'])
    ->whereNumber('permitId')
    ->middleware(['signed', 'throttle:20,1'])
    ->name('scanner.permits.identity');
Route::post('/scanner/officer-session', [ScannerOfficerSessionController::class, 'store'])
    ->middleware('throttle:8,1')
    ->name('scanner.officer-session.store');
Route::delete('/scanner/officer-session', [ScannerOfficerSessionController::class, 'destroy'])
    ->name('scanner.officer-session.destroy');

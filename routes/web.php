<?php

use App\Http\Controllers\Enrollment\ShowEnrollmentIndexController;
use App\Http\Controllers\LiveSessions\ShowLiveSessionChatController;
use App\Http\Controllers\LiveSessions\ShowLiveSessionIndexController;
use App\Http\Controllers\Training\ShowTrainingChatController;
use App\Http\Controllers\Training\ShowTrainingIndexController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    if (auth()->check()) {
        return to_route('live-sessions.index');
    }

    return to_route('login');
})->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::redirect('live-session', 'live-sessions')->name('live-session');
    Route::get('live-sessions', ShowLiveSessionIndexController::class)->name('live-sessions.index');
    Route::get('live-sessions/{liveSession}/chat', ShowLiveSessionChatController::class)->name('live-sessions.chat');
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');
    Route::get('enrollment', ShowEnrollmentIndexController::class)->name('enrollment');
    Route::get('training', ShowTrainingIndexController::class)->name('training');
    Route::get('training/{session}/chat', ShowTrainingChatController::class)->name('training.chat');
});

require __DIR__.'/settings.php';

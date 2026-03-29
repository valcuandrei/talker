<?php

use App\Http\Controllers\Enrollment\ShowEnrollmentIndexController;
use App\Http\Controllers\Training\ShowTrainingChatController;
use App\Http\Controllers\Training\ShowTrainingIndexController;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Features;

Route::inertia('/', 'Welcome', [
    'canRegister' => Features::enabled(Features::registration()),
])->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');
    Route::get('enrollment', ShowEnrollmentIndexController::class)->name('enrollment');
    Route::get('training', ShowTrainingIndexController::class)->name('training');
    Route::get('training/{session}/chat', ShowTrainingChatController::class)->name('training.chat');
});

require __DIR__.'/settings.php';

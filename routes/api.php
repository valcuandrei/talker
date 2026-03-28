<?php

use App\Http\Controllers\Api\AcceptTrainingExampleController;
use App\Http\Controllers\Api\DeleteTrainingMessageController;
use App\Http\Controllers\Api\DeleteTrainingSessionController;
use App\Http\Controllers\Api\ShowTrainingSessionController;
use App\Http\Controllers\Api\TrainingChatController;
use App\Http\Controllers\Api\TrainingExampleController;
use App\Http\Controllers\Api\TrainingSessionController;
use App\Http\Controllers\Api\TrainingSessionIndexController;
use App\Http\Controllers\Api\UpdateTrainingSessionController;
use Illuminate\Support\Facades\Route;

Route::get('training/sessions', TrainingSessionIndexController::class)->name('api.training.sessions.index');
Route::post('training/sessions', TrainingSessionController::class)->name('api.training.sessions.store');
Route::get('training/sessions/{session}', ShowTrainingSessionController::class)->name('api.training.sessions.show');
Route::patch('training/sessions/{session}', UpdateTrainingSessionController::class)->name('api.training.sessions.update');
Route::delete('training/sessions/{session}', DeleteTrainingSessionController::class)->name('api.training.sessions.destroy');
Route::post('training/chat', TrainingChatController::class)->name('api.training.chat');
Route::post('training/examples', TrainingExampleController::class)->name('api.training.examples.store');
Route::patch('training/messages/{message}/accept', AcceptTrainingExampleController::class)->name('api.training.messages.accept');
Route::delete('training/messages/{message}', DeleteTrainingMessageController::class)->name('api.training.messages.destroy');

<?php

use App\Http\Controllers\RegistrationController;
use App\Http\Controllers\TrainingController;
use Illuminate\Support\Facades\Route;

Route::apiResource('trainings', TrainingController::class);
Route::get('/trainings/{training}/registrations', [RegistrationController::class, 'forTraining']);

Route::apiResource('registrations', RegistrationController::class);

<?php

use App\Http\Controllers\Api\CompanyController;
use App\Http\Controllers\Api\EmployeeController;
use App\Http\Controllers\Api\ProjectController;
use App\Http\Controllers\Api\TaskController;
use App\Http\Controllers\Api\TimeEntryController;
use Illuminate\Support\Facades\Route;

Route::get('companies', [CompanyController::class, 'index']);
Route::get('companies/{company}/employees', [EmployeeController::class, 'index']);
Route::get('companies/{company}/projects', [ProjectController::class, 'index']);
Route::get('companies/{company}/tasks', [TaskController::class, 'index']);
Route::get('companies/{company}/employees/{employee}/projects', [EmployeeController::class, 'projects']);
Route::post('time-entries', [TimeEntryController::class, 'store']);
Route::patch('time-entries/{entry}', [TimeEntryController::class, 'update']);
Route::get('time-entries', [TimeEntryController::class, 'index']);

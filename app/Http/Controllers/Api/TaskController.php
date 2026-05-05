<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\TaskResource;
use App\Models\Company;

class TaskController extends Controller
{
    public function index(Company $company)
    {
        return TaskResource::collection(
            $company->tasks()->orderBy('name')->get()
        );
    }
}

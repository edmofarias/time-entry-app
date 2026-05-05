<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProjectResource;
use App\Models\Company;

class ProjectController extends Controller
{
    public function index(Company $company)
    {
        return ProjectResource::collection(
            $company->projects()->orderBy('name')->get()
        );
    }
}

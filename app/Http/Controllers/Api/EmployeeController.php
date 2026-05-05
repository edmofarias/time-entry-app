<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\EmployeeResource;
use App\Http\Resources\ProjectResource;
use App\Models\Company;
use App\Models\Employee;

class EmployeeController extends Controller
{
    public function index(Company $company)
    {
        return EmployeeResource::collection(
            $company->employees()->orderBy('name')->get()
        );
    }

    public function projects(Company $company, Employee $employee)
    {
        return ProjectResource::collection(
            $employee->projects()
                ->where('company_id', $company->id)
                ->orderBy('name')
                ->get()
        );
    }
}

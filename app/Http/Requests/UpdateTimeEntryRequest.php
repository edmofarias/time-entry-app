<?php

namespace App\Http\Requests;

use App\Models\Project;
use App\Models\Task;
use App\Services\HoursParser;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;

class UpdateTimeEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $companyId  = (int) $this->input('company_id', 0);
        $employeeId = (int) $this->input('employee_id', 0);
        $parser     = app(HoursParser::class);

        $projectRules = [
            'required', 'integer', 'exists:projects,id',
            function ($attribute, $value, $fail) use ($companyId) {
                if ($companyId && Project::where('id', $value)->where('company_id', $companyId)->doesntExist()) {
                    $fail('The project does not belong to the selected company.');
                }
            },
        ];

        if ($employeeId) {
            $projectRules[] = function ($attribute, $value, $fail) use ($employeeId) {
                if (! DB::table('employee_project')
                    ->where('employee_id', $employeeId)
                    ->where('project_id', $value)
                    ->exists()) {
                    $fail('The employee is not assigned to the selected project.');
                }
            };
        }

        return [
            'company_id'  => ['required', 'integer', 'exists:companies,id'],
            'entry_date'  => ['required', 'date'],
            'employee_id' => [
                'required', 'integer', 'exists:employees,id',
                function ($attribute, $value, $fail) use ($companyId) {
                    if ($companyId && ! DB::table('company_employee')
                        ->where('company_id', $companyId)
                        ->where('employee_id', $value)
                        ->exists()) {
                        $fail('The employee does not belong to the selected company.');
                    }
                },
            ],
            'project_id'  => $projectRules,
            'task_id'     => [
                'required', 'integer', 'exists:tasks,id',
                function ($attribute, $value, $fail) use ($companyId) {
                    if ($companyId && Task::where('id', $value)->where('company_id', $companyId)->doesntExist()) {
                        $fail('The task does not belong to the selected company.');
                    }
                },
            ],
            'hours'       => [
                'required', 'string',
                function ($attribute, $value, $fail) use ($parser) {
                    try {
                        $parser->parse($value);
                    } catch (\InvalidArgumentException $e) {
                        $fail($e->getMessage());
                    }
                },
            ],
        ];
    }
}

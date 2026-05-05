<?php

namespace App\Http\Requests;

use App\Models\Project;
use App\Models\Task;
use App\Services\HoursParser;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;

class StoreTimeEntriesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $rules = [
            'entries' => ['required', 'array', 'min:1'],
            'entries.*.company_id' => ['required', 'integer', 'exists:companies,id'],
            'entries.*.entry_date' => ['required', 'date'],
            'entries.*.employee_id' => ['required', 'integer', 'exists:employees,id'],
            'entries.*.project_id' => ['required', 'integer', 'exists:projects,id'],
            'entries.*.task_id' => ['required', 'integer', 'exists:tasks,id'],
            'entries.*.hours' => ['required', 'string'],
        ];

        $entries = $this->input('entries', []);
        $parser = app(HoursParser::class);

        foreach ($entries as $i => $entry) {
            $companyId = (int) ($entry['company_id'] ?? 0);
            $employeeId = (int) ($entry['employee_id'] ?? 0);

            // Employee must belong to company
            $rules["entries.{$i}.employee_id"][] = function ($attribute, $value, $fail) use ($companyId) {
                if (
                    $companyId && !DB::table('company_employee')
                        ->where('company_id', $companyId)
                        ->where('employee_id', $value)
                        ->exists()
                ) {
                    $fail('The employee does not belong to the selected company.');
                }
            };

            $rules["entries.{$i}.project_id"][] = function ($attribute, $value, $fail) use ($companyId, $employeeId) {
                // Project must belong to company
                if ($companyId && Project::where('id', $value)->where('company_id', $companyId)->doesntExist()) {
                    $fail('The project does not belong to the selected company.');
                }

                // Employee must be assigned to project
                if (
                    $employeeId && !DB::table('employee_project')
                        ->where('employee_id', $employeeId)
                        ->where('project_id', $value)
                        ->exists()
                ) {
                    $fail('The employee is not assigned to the selected project.');
                }
            };

            // Task must belong to company
            $rules["entries.{$i}.task_id"][] = function ($attribute, $value, $fail) use ($companyId) {
                if ($companyId && Task::where('id', $value)->where('company_id', $companyId)->doesntExist()) {
                    $fail('The task does not belong to the selected company.');
                }
            };

            // Hours format validation
            $rules["entries.{$i}.hours"][] = function ($attribute, $value, $fail) use ($parser) {
                try {
                    $parser->parse($value);
                } catch (\InvalidArgumentException $e) {
                    $fail($e->getMessage());
                }
            };
        }

        return $rules;
    }
}

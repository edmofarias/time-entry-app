<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\Employee;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use Illuminate\Database\Seeder;

class DevSeeder extends Seeder
{
    public function run(): void
    {
        // 3 companies
        $companies = Company::factory(3)->create();

        // 8 employees, each assigned to 1-2 companies
        $employees = Employee::factory(8)->create();

        foreach ($employees as $i => $employee) {
            $primary = $companies[$i % 3];
            $employee->companies()->attach($primary->id);

            // Every other employee also belongs to a second company
            if ($i % 2 === 0) {
                $secondary = $companies[($i + 1) % 3];
                $employee->companies()->attach($secondary->id);
            }
        }

        // Per company: 4-6 projects and 3-5 tasks
        $projectsByCompany = [];
        $tasksByCompany = [];

        foreach ($companies as $company) {
            $projectCount = rand(4, 6);
            $projects = Project::factory($projectCount)->create(['company_id' => $company->id]);
            $projectsByCompany[$company->id] = $projects;

            $taskCount = rand(3, 5);
            $tasks = Task::factory($taskCount)->create(['company_id' => $company->id]);
            $tasksByCompany[$company->id] = $tasks;

            // Per project: attach 2-4 employees that belong to this company
            $companyEmployees = $company->employees;
            foreach ($projects as $project) {
                $count = min(rand(2, 4), $companyEmployees->count());
                $toAttach = $companyEmployees->random($count);
                $project->employees()->attach($toAttach->pluck('id'));
            }
        }

        // ~25 time entries over last 30 days, respecting BR1 + BR2
        $entryCount = 0;
        $usedSlots = []; // (employee_id, entry_date) => project_id

        $attempts = 0;
        while ($entryCount < 25 && $attempts < 500) {
            $attempts++;

            $company = $companies->random();
            $companyEmployees = $company->employees;

            if ($companyEmployees->isEmpty()) {
                continue;
            }

            $employee = $companyEmployees->random();
            $assignedProjects = $employee->projects()->where('company_id', $company->id)->get();

            if ($assignedProjects->isEmpty()) {
                continue;
            }

            $date = now()->subDays(rand(0, 30))->format('Y-m-d');
            $slotKey = "{$employee->id}|{$date}";

            if (isset($usedSlots[$slotKey])) {
                $project = $assignedProjects->firstWhere('id', $usedSlots[$slotKey]);
                if (! $project) {
                    continue;
                }
            } else {
                $project = $assignedProjects->random();
                $usedSlots[$slotKey] = $project->id;
            }

            $companyTasks = $tasksByCompany[$company->id];
            $task = $companyTasks->random();

            TimeEntry::create([
                'company_id' => $company->id,
                'employee_id' => $employee->id,
                'project_id' => $project->id,
                'task_id' => $task->id,
                'entry_date' => $date,
                'minutes' => rand(30, 480),
            ]);

            $entryCount++;
        }
    }
}

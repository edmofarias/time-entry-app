<?php

namespace Tests\Unit;

use App\Models\Company;
use App\Models\Employee;
use App\Models\Project;
use App\Models\Task;
use App\Services\HoursParser;
use App\Services\TimeEntryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class TimeEntryServiceTest extends TestCase
{
    use RefreshDatabase;

    private TimeEntryService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new TimeEntryService(new HoursParser());
    }

    private function makeFixture(): array
    {
        $company = Company::factory()->create();
        $employee = Employee::factory()->create();
        $project = Project::factory()->create(['company_id' => $company->id]);
        $task = Task::factory()->create(['company_id' => $company->id]);

        $company->employees()->attach($employee->id);
        $project->employees()->attach($employee->id);

        return compact('company', 'employee', 'project', 'task');
    }

    public function test_stores_multiple_rows_for_same_employee_date_same_project(): void
    {
        ['company' => $company, 'employee' => $employee, 'project' => $project, 'task' => $task] = $this->makeFixture();

        $rows = [
            [
                'company_id' => $company->id,
                'employee_id' => $employee->id,
                'project_id' => $project->id,
                'task_id' => $task->id,
                'entry_date' => '2025-01-15',
                'hours' => '2:00',
            ],
            [
                'company_id' => $company->id,
                'employee_id' => $employee->id,
                'project_id' => $project->id,
                'task_id' => $task->id,
                'entry_date' => '2025-01-15',
                'hours' => '3:30',
            ],
        ];

        $result = $this->service->storeBatch($rows);

        $this->assertCount(2, $result);
        $this->assertDatabaseCount('time_entries', 2);
    }

    public function test_rejects_two_rows_with_same_employee_date_but_different_projects(): void
    {
        ['company' => $company, 'employee' => $employee, 'task' => $task] = $this->makeFixture();

        $project1 = Project::factory()->create(['company_id' => $company->id]);
        $project2 = Project::factory()->create(['company_id' => $company->id]);
        $project1->employees()->attach($employee->id);
        $project2->employees()->attach($employee->id);

        $rows = [
            [
                'company_id' => $company->id,
                'employee_id' => $employee->id,
                'project_id' => $project1->id,
                'task_id' => $task->id,
                'entry_date' => '2025-01-15',
                'hours' => '2:00',
            ],
            [
                'company_id' => $company->id,
                'employee_id' => $employee->id,
                'project_id' => $project2->id,
                'task_id' => $task->id,
                'entry_date' => '2025-01-15',
                'hours' => '3:00',
            ],
        ];

        $this->expectException(ValidationException::class);

        try {
            $this->service->storeBatch($rows);
        } catch (ValidationException $e) {
            $this->assertDatabaseCount('time_entries', 0);
            throw $e;
        }
    }
}

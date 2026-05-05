<?php

namespace Tests\Feature\Api;

use App\Models\Company;
use App\Models\Employee;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TimeEntryStoreTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $company = Company::factory()->create();
        $employee = Employee::factory()->create();
        $project = Project::factory()->create(['company_id' => $company->id]);
        $task = Task::factory()->create(['company_id' => $company->id]);

        $company->employees()->attach($employee->id);
        $project->employees()->attach($employee->id);

        return compact('company', 'employee', 'project', 'task');
    }

    public function test_stores_a_valid_entry(): void
    {
        $f = $this->fixture();

        $res = $this->postJson('/api/time-entries', ['entries' => [[
            'company_id' => $f['company']->id,
            'employee_id' => $f['employee']->id,
            'project_id' => $f['project']->id,
            'task_id' => $f['task']->id,
            'entry_date' => '2025-06-01',
            'hours' => '1:30',
        ]]]);

        $res->assertStatus(201)
            ->assertJsonStructure(['data' => [['id', 'formatted_hours', 'entry_date']]]);

        $this->assertDatabaseCount('time_entries', 1);
    }

    public function test_rejects_employee_not_in_company(): void
    {
        $f = $this->fixture();
        $otherEmployee = Employee::factory()->create();

        $res = $this->postJson('/api/time-entries', ['entries' => [[
            'company_id' => $f['company']->id,
            'employee_id' => $otherEmployee->id,
            'project_id' => $f['project']->id,
            'task_id' => $f['task']->id,
            'entry_date' => '2025-06-01',
            'hours' => '2:00',
        ]]]);

        $res->assertStatus(422)
            ->assertJsonValidationErrors(['entries.0.employee_id']);

        $this->assertDatabaseCount('time_entries', 0);
    }

    public function test_rejects_project_from_different_company(): void
    {
        $f = $this->fixture();
        $otherCompany = Company::factory()->create();
        $foreignProject = Project::factory()->create(['company_id' => $otherCompany->id]);

        $res = $this->postJson('/api/time-entries', ['entries' => [[
            'company_id' => $f['company']->id,
            'employee_id' => $f['employee']->id,
            'project_id' => $foreignProject->id,
            'task_id' => $f['task']->id,
            'entry_date' => '2025-06-01',
            'hours' => '2:00',
        ]]]);

        $res->assertStatus(422)
            ->assertJsonValidationErrors(['entries.0.project_id']);

        $this->assertDatabaseCount('time_entries', 0);
    }

    public function test_rejects_employee_not_assigned_to_project(): void
    {
        $f = $this->fixture();
        $unassignedEmployee = Employee::factory()->create();
        $f['company']->employees()->attach($unassignedEmployee->id);

        $res = $this->postJson('/api/time-entries', ['entries' => [[
            'company_id' => $f['company']->id,
            'employee_id' => $unassignedEmployee->id,
            'project_id' => $f['project']->id,
            'task_id' => $f['task']->id,
            'entry_date' => '2025-06-01',
            'hours' => '2:00',
        ]]]);

        $res->assertStatus(422)
            ->assertJsonValidationErrors(['entries.0.project_id']);

        $this->assertDatabaseCount('time_entries', 0);
    }

    public function test_rejects_two_rows_with_same_employee_date_different_projects(): void
    {
        $f = $this->fixture();
        $project2 = Project::factory()->create(['company_id' => $f['company']->id]);
        $f['employee']->projects()->attach($project2->id);

        $res = $this->postJson('/api/time-entries', ['entries' => [
            [
                'company_id' => $f['company']->id,
                'employee_id' => $f['employee']->id,
                'project_id' => $f['project']->id,
                'task_id' => $f['task']->id,
                'entry_date' => '2025-06-01',
                'hours' => '2:00',
            ],
            [
                'company_id' => $f['company']->id,
                'employee_id' => $f['employee']->id,
                'project_id' => $project2->id,
                'task_id' => $f['task']->id,
                'entry_date' => '2025-06-01',
                'hours' => '3:00',
            ],
        ]]);

        $res->assertStatus(422);
        $this->assertDatabaseCount('time_entries', 0);
    }

    public function test_rejects_new_row_conflicting_with_existing_entry(): void
    {
        $f = $this->fixture();
        $project2 = Project::factory()->create(['company_id' => $f['company']->id]);
        $f['employee']->projects()->attach($project2->id);

        TimeEntry::create([
            'company_id' => $f['company']->id,
            'employee_id' => $f['employee']->id,
            'project_id' => $f['project']->id,
            'task_id' => $f['task']->id,
            'entry_date' => '2025-06-01',
            'minutes' => 120,
        ]);

        $res = $this->postJson('/api/time-entries', ['entries' => [[
            'company_id' => $f['company']->id,
            'employee_id' => $f['employee']->id,
            'project_id' => $project2->id,
            'task_id' => $f['task']->id,
            'entry_date' => '2025-06-01',
            'hours' => '1:00',
        ]]]);

        $res->assertStatus(422);
        $this->assertDatabaseCount('time_entries', 1);
    }

    public function test_accepts_multiple_tasks_same_employee_date_project(): void
    {
        $f = $this->fixture();
        $task2 = Task::factory()->create(['company_id' => $f['company']->id]);

        $res = $this->postJson('/api/time-entries', ['entries' => [
            [
                'company_id' => $f['company']->id,
                'employee_id' => $f['employee']->id,
                'project_id' => $f['project']->id,
                'task_id' => $f['task']->id,
                'entry_date' => '2025-06-01',
                'hours' => '2:00',
            ],
            [
                'company_id' => $f['company']->id,
                'employee_id' => $f['employee']->id,
                'project_id' => $f['project']->id,
                'task_id' => $task2->id,
                'entry_date' => '2025-06-01',
                'hours' => '3:00',
            ],
        ]]);

        $res->assertStatus(201);
        $this->assertDatabaseCount('time_entries', 2);
    }

    public function test_rejects_bad_hours_format(): void
    {
        $f = $this->fixture();

        $res = $this->postJson('/api/time-entries', ['entries' => [[
            'company_id' => $f['company']->id,
            'employee_id' => $f['employee']->id,
            'project_id' => $f['project']->id,
            'task_id' => $f['task']->id,
            'entry_date' => '2025-06-01',
            'hours' => 'not-valid',
        ]]]);

        $res->assertStatus(422)
            ->assertJsonValidationErrors(['entries.0.hours']);

        $this->assertDatabaseCount('time_entries', 0);
    }
}

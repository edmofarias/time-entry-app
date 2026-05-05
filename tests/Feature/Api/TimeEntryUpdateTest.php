<?php

namespace Tests\Feature\Api;

use App\Models\Company;
use App\Models\Employee;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TimeEntryUpdateTest extends TestCase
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

        $entry = TimeEntry::create([
            'company_id' => $company->id,
            'employee_id' => $employee->id,
            'project_id' => $project->id,
            'task_id' => $task->id,
            'entry_date' => '2025-06-01',
            'minutes' => 120,
        ]);

        return compact('company', 'employee', 'project', 'task', 'entry');
    }

    private function validPayload(array $f, array $overrides = []): array
    {
        return array_merge([
            'company_id'  => $f['company']->id,
            'employee_id' => $f['employee']->id,
            'project_id'  => $f['project']->id,
            'task_id'     => $f['task']->id,
            'entry_date'  => '2025-06-01',
            'hours'       => '3:00',
        ], $overrides);
    }

    public function test_updates_a_valid_entry(): void
    {
        $f = $this->fixture();

        $res = $this->patchJson("/api/time-entries/{$f['entry']->id}", $this->validPayload($f, ['hours' => '4:30']));

        $res->assertOk()
            ->assertJsonPath('data.minutes', 270)
            ->assertJsonPath('data.formatted_hours', '04:30');

        $this->assertDatabaseHas('time_entries', ['id' => $f['entry']->id, 'minutes' => 270]);
    }

    public function test_rejects_employee_not_in_company(): void
    {
        $f = $this->fixture();
        $other = Employee::factory()->create();

        $res = $this->patchJson("/api/time-entries/{$f['entry']->id}", $this->validPayload($f, ['employee_id' => $other->id]));

        $res->assertStatus(422)->assertJsonValidationErrors(['employee_id']);
    }

    public function test_rejects_project_from_different_company(): void
    {
        $f = $this->fixture();
        $otherCompany = Company::factory()->create();
        $foreignProject = Project::factory()->create(['company_id' => $otherCompany->id]);

        $res = $this->patchJson("/api/time-entries/{$f['entry']->id}", $this->validPayload($f, ['project_id' => $foreignProject->id]));

        $res->assertStatus(422)->assertJsonValidationErrors(['project_id']);
    }

    public function test_rejects_employee_not_assigned_to_project(): void
    {
        $f = $this->fixture();
        $unassigned = Employee::factory()->create();
        $f['company']->employees()->attach($unassigned->id);

        $res = $this->patchJson("/api/time-entries/{$f['entry']->id}", $this->validPayload($f, ['employee_id' => $unassigned->id]));

        $res->assertStatus(422)->assertJsonValidationErrors(['project_id']);
    }

    public function test_rejects_update_conflicting_with_different_existing_entry(): void
    {
        $f = $this->fixture();

        $project2 = Project::factory()->create(['company_id' => $f['company']->id]);
        $f['employee']->projects()->attach($project2->id);

        // A separate existing entry on the same date with project2
        TimeEntry::create([
            'company_id'  => $f['company']->id,
            'employee_id' => $f['employee']->id,
            'project_id'  => $project2->id,
            'task_id'     => $f['task']->id,
            'entry_date'  => '2025-07-01',
            'minutes'     => 60,
        ]);

        // Try to move the original entry to the same date with the original project
        $res = $this->patchJson("/api/time-entries/{$f['entry']->id}", $this->validPayload($f, [
            'entry_date' => '2025-07-01',
            'project_id' => $f['project']->id,
        ]));

        $res->assertStatus(422)->assertJsonValidationErrors(['project_id']);
    }

    public function test_allows_update_without_self_conflict(): void
    {
        $f = $this->fixture();

        // Updating the same entry (same employee, date, project) should succeed — no self-conflict.
        $res = $this->patchJson("/api/time-entries/{$f['entry']->id}", $this->validPayload($f, ['hours' => '6:00']));

        $res->assertOk();
        $this->assertDatabaseHas('time_entries', ['id' => $f['entry']->id, 'minutes' => 360]);
    }

    public function test_rejects_bad_hours_format(): void
    {
        $f = $this->fixture();

        $res = $this->patchJson("/api/time-entries/{$f['entry']->id}", $this->validPayload($f, ['hours' => 'bad']));

        $res->assertStatus(422)->assertJsonValidationErrors(['hours']);
    }

    public function test_returns_404_for_nonexistent_entry(): void
    {
        $res = $this->patchJson('/api/time-entries/99999', [
            'company_id' => 1, 'employee_id' => 1, 'project_id' => 1,
            'task_id' => 1, 'entry_date' => '2025-06-01', 'hours' => '1:00',
        ]);

        $res->assertStatus(404);
    }
}

<?php

namespace Tests\Feature\Api;

use App\Models\Company;
use App\Models\Employee;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TimeEntryIndexTest extends TestCase
{
    use RefreshDatabase;

    private function createEntry(array $overrides = []): TimeEntry
    {
        $company = $overrides['company'] ?? Company::factory()->create();
        $employee = $overrides['employee'] ?? Employee::factory()->create();
        $project = $overrides['project'] ?? Project::factory()->create(['company_id' => $company->id]);
        $task = $overrides['task'] ?? Task::factory()->create(['company_id' => $company->id]);

        $company->employees()->attach($employee->id);
        $project->employees()->attach($employee->id);

        return TimeEntry::create([
            'company_id' => $company->id,
            'employee_id' => $employee->id,
            'project_id' => $project->id,
            'task_id' => $task->id,
            'entry_date' => $overrides['entry_date'] ?? '2025-06-01',
            'minutes' => $overrides['minutes'] ?? 120,
        ]);
    }

    public function test_returns_paginated_entries_with_correct_structure(): void
    {
        $this->createEntry();
        $this->createEntry();

        $res = $this->getJson('/api/time-entries');

        $res->assertOk()
            ->assertJsonStructure([
                'data' => [['id', 'entry_date', 'minutes', 'formatted_hours', 'company', 'employee', 'project', 'task']],
                'links',
                'meta',
            ]);
    }

    public function test_filters_by_company_id(): void
    {
        $company1 = Company::factory()->create();
        $company2 = Company::factory()->create();

        $this->createEntry(['company' => $company1]);
        $this->createEntry(['company' => $company1]);
        $this->createEntry(['company' => $company2]);

        $res = $this->getJson("/api/time-entries?company_id={$company1->id}");

        $res->assertOk()
            ->assertJsonCount(2, 'data');

        foreach ($res->json('data') as $entry) {
            $this->assertEquals($company1->id, $entry['company_id']);
        }
    }

    public function test_searches_by_employee_name(): void
    {
        $company = Company::factory()->create();
        $named = Employee::factory()->create(['name' => 'Alice Wonderland']);
        $other = Employee::factory()->create(['name' => 'Bob Builder']);

        $company->employees()->attach([$named->id, $other->id]);

        $project = Project::factory()->create(['company_id' => $company->id]);
        $project->employees()->attach([$named->id, $other->id]);

        $task = Task::factory()->create(['company_id' => $company->id]);

        TimeEntry::create(['company_id' => $company->id, 'employee_id' => $named->id, 'project_id' => $project->id, 'task_id' => $task->id, 'entry_date' => '2025-06-01', 'minutes' => 60]);
        TimeEntry::create(['company_id' => $company->id, 'employee_id' => $other->id, 'project_id' => $project->id, 'task_id' => $task->id, 'entry_date' => '2025-06-02', 'minutes' => 60]);

        $res = $this->getJson('/api/time-entries?q=Alice');

        $res->assertOk()
            ->assertJsonCount(1, 'data');

        $this->assertStringContainsString('Alice', $res->json('data.0.employee.name'));
    }

    public function test_sorts_by_entry_date_ascending(): void
    {
        $this->createEntry(['entry_date' => '2025-06-03']);
        $this->createEntry(['entry_date' => '2025-06-01']);
        $this->createEntry(['entry_date' => '2025-06-02']);

        $res = $this->getJson('/api/time-entries?sort=date&direction=asc');

        $res->assertOk();

        $dates = collect($res->json('data'))->pluck('entry_date')->toArray();
        $this->assertEquals(['2025-06-01', '2025-06-02', '2025-06-03'], $dates);
    }

    public function test_respects_per_page_parameter(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->createEntry();
        }

        $res = $this->getJson('/api/time-entries?per_page=50');

        $res->assertOk();
        $this->assertEquals(50, $res->json('meta.per_page'));
    }
}

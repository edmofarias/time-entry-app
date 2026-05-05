<?php

namespace Tests\Feature\Api;

use App\Models\Company;
use App\Models\Employee;
use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompanyApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_returns_all_companies(): void
    {
        Company::factory(3)->create();

        $res = $this->getJson('/api/companies');

        $res->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonStructure(['data' => [['id', 'name']]]);
    }

    public function test_returns_only_employees_linked_to_company(): void
    {
        $company = Company::factory()->create();
        $linked = Employee::factory(2)->create();
        $unlinked = Employee::factory()->create();

        $company->employees()->attach($linked->pluck('id'));

        $res = $this->getJson("/api/companies/{$company->id}/employees");

        $res->assertOk()
            ->assertJsonCount(2, 'data');

        $ids = collect($res->json('data'))->pluck('id');
        $this->assertTrue($ids->contains($linked[0]->id));
        $this->assertTrue($ids->contains($linked[1]->id));
        $this->assertFalse($ids->contains($unlinked->id));
    }

    public function test_returns_projects_for_employee_in_company(): void
    {
        $company = Company::factory()->create();
        $employee = Employee::factory()->create();
        $company->employees()->attach($employee->id);

        $assignedProject = Project::factory()->create(['company_id' => $company->id]);
        Project::factory()->create(['company_id' => $company->id]);

        $employee->projects()->attach($assignedProject->id);

        $res = $this->getJson("/api/companies/{$company->id}/employees/{$employee->id}/projects");

        $res->assertOk()
            ->assertJsonCount(1, 'data');

        $this->assertEquals($assignedProject->id, $res->json('data.0.id'));
    }
}

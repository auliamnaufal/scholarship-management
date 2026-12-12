<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class WarehouseDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_coordinator_can_open_warehouse_dashboard(): void
    {
        $coordinator = User::factory()->create();
        $coordinator->assignRole(Role::findOrCreate('coordinator'));

        $this->actingAs($coordinator)
            ->get(route('coordinator.warehouse'))
            ->assertOk()
            ->assertSee('Dashboard eksekutif', false)
            ->assertSee('Pencairan Dana', false)
            ->assertSee('Penilaian Reviewer', false)
            ->assertSee('vendor/dw-dashboard/style.css', false)
            ->assertSee('vendor/dw-dashboard/app.js?v=3', false)
            ->assertSee('DW_API', false)
            ->assertDontSee('dw_edufund.js', false)
            ->assertDontSee('sql-wasm', false);
    }

    public function test_student_cannot_open_warehouse_dashboard(): void
    {
        $student = User::factory()->create();
        $student->assignRole(Role::findOrCreate('student'));

        $this->actingAs($student)
            ->get(route('coordinator.warehouse'))
            ->assertForbidden();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('coordinator.warehouse'))->assertRedirect(route('login'));
    }
}

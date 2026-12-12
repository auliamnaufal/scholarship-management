<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;
use Throwable;

/**
 * Dashboard analitik membaca langsung dari basis data data warehouse (MySQL),
 * bukan dari salinan berkas di peramban.
 */
class WarehouseQueryTest extends TestCase
{
    use RefreshDatabase;

    private function coordinator(): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate('coordinator'));

        return $user;
    }

    private function skipWithoutWarehouse(): void
    {
        try {
            $rows = DB::connection('dw')->selectOne('SELECT COUNT(*) AS n FROM fact_pencairan');
        } catch (Throwable $e) {
            $this->markTestSkipped('Basis data dw_edufund tidak tersedia: '.$e->getMessage());
        }

        if (! (int) ($rows->n ?? 0)) {
            $this->markTestSkipped('Tabel fact_pencairan kosong.');
        }
    }

    public function test_dashboard_reads_totals_from_mysql_data_warehouse(): void
    {
        $this->skipWithoutWarehouse();

        $res = $this->actingAs($this->coordinator())->postJson(route('coordinator.warehouse.query'), [
            'sql' => 'SELECT SUM(jumlah_dana) dana, COUNT(*) n FROM fact_pencairan',
        ]);

        $res->assertOk()->assertJsonPath('columns', ['dana', 'n']);

        $values = $res->json('values');
        $this->assertSame(253600000.0, (float) $values[0][0]);
        $this->assertSame(126, $values[0][1]);
    }

    public function test_query_rejects_writes(): void
    {
        $this->actingAs($this->coordinator())
            ->postJson(route('coordinator.warehouse.query'), ['sql' => 'DELETE FROM fact_pencairan'])
            ->assertStatus(422);
    }

    public function test_query_rejects_tables_outside_the_data_warehouse(): void
    {
        $this->actingAs($this->coordinator())
            ->postJson(route('coordinator.warehouse.query'), ['sql' => 'SELECT * FROM users'])
            ->assertStatus(422);
    }

    public function test_query_rejects_stacked_statements(): void
    {
        $this->actingAs($this->coordinator())
            ->postJson(route('coordinator.warehouse.query'), ['sql' => 'SELECT 1; DROP TABLE fact_pencairan'])
            ->assertStatus(422);
    }

    public function test_student_cannot_query_the_data_warehouse(): void
    {
        $student = User::factory()->create();
        $student->assignRole(Role::findOrCreate('student'));

        $this->actingAs($student)
            ->postJson(route('coordinator.warehouse.query'), ['sql' => 'SELECT 1'])
            ->assertForbidden();
    }
}

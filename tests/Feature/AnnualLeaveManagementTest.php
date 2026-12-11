<?php

namespace Tests\Feature;

use App\Models\LeaveAdjustmentHistory;
use App\Models\User;
use App\Models\UserAnnualLeave;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnnualLeaveManagementTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $employee1;
    protected User $employee2;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->admin = User::where('username', 'admin')->first()
            ?? User::factory()->create(['username' => 'admin', 'role' => 'admin']);

        $employees = User::where('id', '!=', $this->admin->id)->where('is_active', true)->take(2)->get();
        $this->employee1 = $employees[0];
        $this->employee2 = $employees[1];
    }

    public function test_admin_can_access_annual_leaves_index(): void
    {
        $response = $this->actingAs($this->admin)->get(route('admin.annual-leaves.index', [
            'year' => 2026,
            'tab' => 'employees',
        ]));

        $response->assertStatus(200);
        $response->assertSee('Manajemen Cuti Tahunan Pegawai');
        $response->assertSee('Daftar Pegawai', false);
        $response->assertDontSee('Total Kuota Dialokasikan');
    }

    public function test_searching_employees_does_not_throw_nip_column_error(): void
    {
        $response = $this->actingAs($this->admin)->get(route('admin.annual-leaves.index', [
            'year' => 2026,
            'tab' => 'employees',
            'search' => 'INAS',
        ]));

        $response->assertStatus(200);
    }

    public function test_admin_can_view_mass_holiday_tab(): void
    {
        $response = $this->actingAs($this->admin)->get(route('admin.annual-leaves.index', [
            'year' => 2026,
            'tab' => 'mass_holiday',
        ]));

        $response->assertStatus(200);
        $response->assertSee('Antisipasi Hari Libur Perusahaan / Cuti Bersama');
        $response->assertSee('Pengurangan Cuti Tahunan Massal');
        $response->assertSee('Terapkan Pengurangan Cuti Massal');
    }

    public function test_global_adjustment_increases_quota_for_all_users(): void
    {
        $response = $this->actingAs($this->admin)->post(route('admin.annual-leaves.adjust-global'), [
            'year' => 2026,
            'action_type' => 'add',
            'days' => 2,
            'reason' => 'Bonus cuti tahunan bersama proyek sukses',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('status');

        $this->assertEquals(14, $this->employee1->fresh()->getAnnualLeaveQuota(2026));
        $this->assertEquals(14, $this->employee2->fresh()->getAnnualLeaveQuota(2026));

        $this->assertDatabaseHas('leave_adjustment_histories', [
            'user_id' => $this->employee1->id,
            'action_type' => 'add',
            'days' => 2,
            'year' => 2026,
        ]);
    }

    public function test_selected_employee_adjustment_updates_single_user(): void
    {
        $response = $this->actingAs($this->admin)->post(route('admin.annual-leaves.adjust-selected'), [
            'year' => 2026,
            'user_ids' => [$this->employee1->id],
            'action_type' => 'deduct',
            'days' => 1,
            'reason' => 'Penyesuaian khusus individu',
            'allow_negative' => 1,
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('status');

        $this->assertEquals(11, $this->employee1->fresh()->getAnnualLeaveQuota(2026));
        $this->assertEquals(12, $this->employee2->fresh()->getAnnualLeaveQuota(2026));
    }

    public function test_mass_holiday_deduction_applies_successfully(): void
    {
        $response = $this->actingAs($this->admin)->post(route('admin.annual-leaves.mass-holiday'), [
            'year' => 2026,
            'holiday_name' => 'Cuti Bersama Hari Raya Idulfitri 1447 H',
            'days' => 1,
            'target_scope' => 'all',
            'deduct_quota' => 1,
            'allow_negative' => 1,
            'notes' => 'Surat Edaran Direksi',
        ]);

        $response->assertRedirect(route('admin.annual-leaves.index', ['year' => 2026, 'tab' => 'mass_holiday']));
        $response->assertSessionHas('status');

        $this->assertDatabaseHas('leave_adjustment_histories', [
            'action_type' => LeaveAdjustmentHistory::ACTION_MASS_HOLIDAY,
            'days' => 1,
            'year' => 2026,
        ]);
    }

    public function test_has_policy_access_checkbox_strictly_controls_manajemen_kebijakan_menu_and_route_access(): void
    {
        // HC/GA users without has_policy_access checked (even inside Human Capital - SLI) cannot see Manajemen Kebijakan
        $rani = User::where('username', 'rani.ap')->firstOrFail();
        $gaStaff = User::where('username', 'khoirul.a')->firstOrFail();
        $imelda = User::where('username', 'imelda.i')->firstOrFail();

        $this->assertFalse((bool) $rani->has_policy_access);
        $this->assertFalse((bool) $gaStaff->has_policy_access);
        $this->assertTrue((bool) $imelda->has_policy_access);

        $this->actingAs($rani)->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('Manajemen Kebijakan');

        $this->actingAs($rani)->get(route('admin.annual-leaves.index'))
            ->assertStatus(403);

        $this->actingAs($gaStaff)->get(route('admin.annual-leaves.index'))
            ->assertStatus(403);

        $this->actingAs($imelda)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Manajemen Kebijakan');

        // Grant policy access to rani.ap via Master Pegawai update
        $this->actingAs($this->admin)->put(route('admin.users.update', $rani->id), [
            'name' => $rani->name,
            'employee_id' => $rani->employee_id,
            'username' => $rani->username,
            'email' => $rani->email,
            'division_id' => $rani->division_id,
            'department_id' => $rani->department_id,
            'position_id' => $rani->position_id,
            'is_active' => 1,
            'has_hc_access' => $rani->has_hc_access ? 1 : 0,
            'has_policy_access' => 1,
        ])->assertRedirect(route('admin.users.index'));

        $this->assertTrue($rani->fresh()->has_policy_access);

        $this->actingAs($rani->fresh())->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Manajemen Kebijakan');

        $this->actingAs($rani->fresh())->get(route('admin.annual-leaves.index'))
            ->assertOk();

        // Revoke policy access via Master Pegawai update (unchecked)
        $this->actingAs($this->admin)->put(route('admin.users.update', $rani->id), [
            'name' => $rani->name,
            'employee_id' => $rani->employee_id,
            'username' => $rani->username,
            'email' => $rani->email,
            'division_id' => $rani->division_id,
            'department_id' => $rani->department_id,
            'position_id' => $rani->position_id,
            'is_active' => 1,
            'has_hc_access' => $rani->has_hc_access ? 1 : 0,
        ])->assertRedirect(route('admin.users.index'));

        $this->assertFalse($rani->fresh()->has_policy_access);

        $this->actingAs($rani->fresh())->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('Manajemen Kebijakan');

        $this->actingAs($rani->fresh())->get(route('admin.annual-leaves.index'))
            ->assertStatus(403);
    }
}

<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MasterUserDeleteTest extends TestCase
{
    use RefreshDatabase;

    protected User $superadmin;
    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->superadmin = User::where('username', 'superadmin')->firstOrFail();
        $this->admin = User::where('username', 'admin')->firstOrFail();
    }

    public function test_admin_can_view_delete_button_and_permanently_delete_employee(): void
    {
        $target = User::where('username', 'rina.ds')->firstOrFail();
        $subordinate = User::where('username', 'diah.ks')->firstOrFail();
        $subordinate->forceFill(['approver_level2_id' => $target->id])->save();

        $indexResponse = $this->actingAs($this->admin)->get(route('admin.users.index', ['search' => $target->username]));
        $indexResponse->assertOk();
        $indexResponse->assertSee('Hapus');
        $indexResponse->assertSee(route('admin.users.destroy', $target->id));

        $editResponse = $this->actingAs($this->admin)->get(route('admin.users.edit', $target->id));
        $editResponse->assertOk();
        $editResponse->assertSee('Hapus Akun Pegawai');
        $editResponse->assertSee(route('admin.users.destroy', $target->id));

        $deleteResponse = $this->actingAs($this->admin)->delete(route('admin.users.destroy', $target->id));
        $deleteResponse->assertRedirect(route('admin.users.index'));
        $deleteResponse->assertSessionHas('success');

        $this->assertDatabaseMissing('users', ['id' => $target->id]);
        $this->assertNull($subordinate->fresh()->approver_level2_id);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'DELETE_USER',
            'user_id' => $this->admin->id,
        ]);
    }

    public function test_admin_cannot_delete_self_or_super_administrator(): void
    {
        // Self-deletion blocked
        $selfResp = $this->actingAs($this->admin)->delete(route('admin.users.destroy', $this->admin->id));
        $selfResp->assertRedirect();
        $selfResp->assertSessionHas('error');
        $this->assertDatabaseHas('users', ['id' => $this->admin->id]);

        // Non-superadmin cannot delete Super Administrator
        $superResp = $this->actingAs($this->admin)->delete(route('admin.users.destroy', $this->superadmin->id));
        $superResp->assertRedirect();
        $superResp->assertSessionHas('error');
        $this->assertDatabaseHas('users', ['id' => $this->superadmin->id]);

        // Last Super Administrator cannot be deleted even by another path
        $lastSuperResp = $this->actingAs($this->superadmin)->delete(route('admin.users.destroy', $this->superadmin->id));
        $lastSuperResp->assertRedirect();
        $lastSuperResp->assertSessionHas('error');
        $this->assertDatabaseHas('users', ['id' => $this->superadmin->id]);
    }
}

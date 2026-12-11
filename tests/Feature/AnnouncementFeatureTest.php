<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\Department;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AnnouncementFeatureTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $employeeDeptA;
    protected User $employeeDeptB;
    protected Department $deptA;
    protected Department $deptB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->admin = User::where('username', 'admin')->firstOrFail();

        $departments = Department::where('is_active', true)->orderBy('id')->take(2)->get();
        $this->assertCount(2, $departments, 'Seeder must provide at least 2 active departments.');
        $this->deptA = $departments[0];
        $this->deptB = $departments[1];

        $employeeRole = Role::firstOrCreate(['name' => 'Employee', 'guard_name' => 'web']);

        $this->employeeDeptA = User::create([
            'name' => 'Pegawai Dept A',
            'username' => 'emp.depta',
            'email' => 'emp.depta@example.test',
            'password' => bcrypt('password'),
            'department_id' => $this->deptA->id,
            'division_id' => $this->deptA->division_id,
            'is_active' => true,
        ]);
        $this->employeeDeptA->assignRole($employeeRole);

        $this->employeeDeptB = User::create([
            'name' => 'Pegawai Dept B',
            'username' => 'emp.deptb',
            'email' => 'emp.deptb@example.test',
            'password' => bcrypt('password'),
            'department_id' => $this->deptB->id,
            'division_id' => $this->deptB->division_id,
            'is_active' => true,
        ]);
        $this->employeeDeptB->assignRole($employeeRole);
    }

    public function test_admin_can_crud_announcements_with_attachment_and_non_admin_is_forbidden(): void
    {
        Storage::fake('public');

        $forbiddenIndex = $this->actingAs($this->employeeDeptA)->get(route('admin.announcements.index'));
        $forbiddenIndex->assertForbidden();

        $forbiddenStore = $this->actingAs($this->employeeDeptA)->post(route('admin.announcements.store'), [
            'title' => 'Tidak Berhak',
            'content' => 'Konten',
            'target_scope' => Announcement::SCOPE_ALL,
        ]);
        $forbiddenStore->assertForbidden();

        $adminIndex = $this->actingAs($this->admin)->get(route('admin.announcements.index'));
        $adminIndex->assertOk();
        $adminIndex->assertSee('Pengumuman');

        $image = UploadedFile::fake()->image('poster-libur.png', 600, 400);

        $storeResp = $this->actingAs($this->admin)->post(route('admin.announcements.store'), [
            'title' => 'Pengumuman Libur Nasional',
            'content' => 'Operasional kantor tutup sementara.',
            'target_scope' => Announcement::SCOPE_ALL,
            'is_popup' => '1',
            'is_active' => '1',
            'attachment' => $image,
        ]);
        $storeResp->assertRedirect(route('admin.announcements.index'));
        $storeResp->assertSessionHas('success');

        $announcement = Announcement::where('title', 'Pengumuman Libur Nasional')->firstOrFail();
        $this->assertTrue($announcement->is_popup);
        $this->assertTrue($announcement->is_active);
        $this->assertNotNull($announcement->attachment_path);
        Storage::disk('public')->assertExists($announcement->attachment_path);

        $attachmentResp = $this->actingAs($this->employeeDeptA)->get(route('announcements.attachment', $announcement->id));
        $attachmentResp->assertOk();

        $updateResp = $this->actingAs($this->admin)->put(route('admin.announcements.update', $announcement->id), [
            'title' => 'Pengumuman Libur Revisi',
            'content' => 'Diperbarui menjadi 2 hari.',
            'target_scope' => Announcement::SCOPE_DEPARTMENTS,
            'department_ids' => [$this->deptA->id],
            'is_popup' => '1',
            'is_active' => '1',
        ]);
        $updateResp->assertRedirect(route('admin.announcements.index'));

        $announcement->refresh();
        $this->assertSame('Pengumuman Libur Revisi', $announcement->title);
        $this->assertSame(Announcement::SCOPE_DEPARTMENTS, $announcement->target_scope);
        $this->assertEquals([$this->deptA->id], $announcement->departments()->pluck('departments.id')->all());

        $toggleResp = $this->actingAs($this->admin)->post(route('admin.announcements.toggle', $announcement->id));
        $toggleResp->assertRedirect();
        $this->assertFalse($announcement->fresh()->is_active);

        $oldPath = $announcement->attachment_path;
        $deleteResp = $this->actingAs($this->admin)->delete(route('admin.announcements.destroy', $announcement->id));
        $deleteResp->assertRedirect(route('admin.announcements.index'));
        $this->assertDatabaseMissing('announcements', ['id' => $announcement->id]);
        Storage::disk('public')->assertMissing($oldPath);
    }

    public function test_target_scope_controls_popup_and_attachment_visibility_per_department(): void
    {
        Storage::fake('public');

        $globalPath = UploadedFile::fake()->image('global.png')->store('announcements', 'public');
        $deptPath = UploadedFile::fake()->create('memo-dept-a.pdf', 100, 'application/pdf')->store('announcements', 'public');

        $globalAnn = Announcement::create([
            'title' => 'Info Umum Perusahaan',
            'content' => 'Untuk semua karyawan SLI.',
            'attachment_path' => $globalPath,
            'attachment_name' => 'global.png',
            'attachment_mime' => 'image/png',
            'target_scope' => Announcement::SCOPE_ALL,
            'is_popup' => true,
            'is_active' => true,
            'start_date' => now()->subDay()->toDateString(),
            'end_date' => now()->addDay()->toDateString(),
            'created_by' => $this->admin->id,
        ]);

        $deptAnn = Announcement::create([
            'title' => 'Briefing Khusus Dept A',
            'content' => 'Hanya untuk departemen terpilih.',
            'attachment_path' => $deptPath,
            'attachment_name' => 'memo-dept-a.pdf',
            'attachment_mime' => 'application/pdf',
            'target_scope' => Announcement::SCOPE_DEPARTMENTS,
            'is_popup' => true,
            'is_active' => true,
            'created_by' => $this->admin->id,
        ]);
        $deptAnn->departments()->sync([$this->deptA->id]);

        $respA = $this->actingAs($this->employeeDeptA)->get(route('dashboard'));
        $respA->assertOk();
        $respA->assertSee('announcement-popup-modal', false);
        $respA->assertSee('items-start', false);
        $respA->assertSee('-translate-y-8', false);
        $respA->assertSee('Tutup');
        $respA->assertDontSee('Mengerti');
        $respA->assertDontSee(now()->subDay()->format('d/m/Y') . ' - ' . now()->addDay()->format('d/m/Y'));
        $respA->assertSee('Info Umum Perusahaan');
        $respA->assertSee('Briefing Khusus Dept A');

        $this->actingAs($this->employeeDeptA)
            ->get(route('announcements.attachment', $deptAnn->id))
            ->assertOk();

        $respB = $this->actingAs($this->employeeDeptB)->get(route('dashboard'));
        $respB->assertOk();
        $respB->assertSee('announcement-popup-modal', false);
        $respB->assertSee('Info Umum Perusahaan');
        $respB->assertDontSee('Briefing Khusus Dept A');

        $this->actingAs($this->employeeDeptB)
            ->get(route('announcements.attachment', $deptAnn->id))
            ->assertForbidden();

        $this->actingAs($this->employeeDeptB)
            ->get(route('announcements.attachment', $globalAnn->id))
            ->assertOk();
    }

    public function test_non_popup_announcement_renders_as_banner_instead_of_popup(): void
    {
        $banner = Announcement::create([
            'title' => 'Pengumuman Banner Biasa',
            'content' => 'Tampil sebagai banner atas tanpa modal pop-up.',
            'target_scope' => Announcement::SCOPE_ALL,
            'is_popup' => false,
            'is_active' => true,
            'created_by' => $this->admin->id,
        ]);

        $response = $this->actingAs($this->employeeDeptA)->get(route('dashboard'));
        $response->assertOk();
        $response->assertSee("data-announcement-banner=\"{$banner->id}\"", false);
        $response->assertSee('Pengumuman Banner Biasa');
        $response->assertDontSee('id="announcement-popup-modal"', false);
    }

    public function test_dismiss_hides_announcement_in_session_and_relogin_shows_it_again(): void
    {
        $popup = Announcement::create([
            'title' => 'Pop Up Wajib Baca',
            'content' => 'Silakan tutup dengan tombol silang setelah membaca.',
            'target_scope' => Announcement::SCOPE_ALL,
            'is_popup' => true,
            'is_active' => true,
            'created_by' => $this->admin->id,
        ]);

        // Initial login via quick-login
        $this->post(route('quick-login'), ['user_id' => $this->employeeDeptA->id])
            ->assertRedirect(route('dashboard'));

        $beforeDismiss = $this->get(route('dashboard'));
        $beforeDismiss->assertOk();
        $beforeDismiss->assertSee('id="announcement-popup-modal"', false);
        $beforeDismiss->assertSee('Pop Up Wajib Baca');

        // Dismiss via X button endpoint
        $this->postJson(route('announcements.dismiss', $popup->id))
            ->assertOk()
            ->assertJson(['ok' => true, 'dismissed_id' => $popup->id]);

        $afterDismiss = $this->get(route('dashboard'));
        $afterDismiss->assertOk();
        $afterDismiss->assertDontSee('id="announcement-popup-modal"', false);
        $afterDismiss->assertDontSee('Pop Up Wajib Baca');

        // Logout and login again -> dismissed list must be cleared so popup reappears
        $this->post(route('logout'));
        $this->post(route('quick-login'), ['user_id' => $this->employeeDeptA->id])
            ->assertRedirect(route('dashboard'));

        $afterRelogin = $this->get(route('dashboard'));
        $afterRelogin->assertOk();
        $afterRelogin->assertSee('id="announcement-popup-modal"', false);
        $afterRelogin->assertSee('Pop Up Wajib Baca');
    }
}

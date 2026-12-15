<?php

namespace Tests\Feature;

use App\Models\FormSubmission;
use App\Models\FormType;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmployeeRecapTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $hr;
    private User $employeeA;
    private User $employeeB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->admin = User::where('username', 'admin')->firstOrFail();
        $this->hr = User::where('username', 'imelda.i')->firstOrFail();
        $this->employeeA = User::where('username', 'nuraini')->firstOrFail();
        $this->employeeB = User::where('username', 'ayunur')->firstOrFail();
    }

    public function test_regular_employee_cannot_access_employee_recap_while_admin_and_hr_can(): void
    {
        $this->actingAs($this->employeeA)
            ->get(route('recap.index'))
            ->assertStatus(403);

        $this->actingAs($this->employeeA)
            ->get(route('recap.show', $this->employeeB->id))
            ->assertStatus(403);

        $this->actingAs($this->admin)
            ->get(route('recap.index'))
            ->assertOk()
            ->assertSee($this->employeeA->name);

        $this->actingAs($this->hr)
            ->get(route('recap.index'))
            ->assertOk()
            ->assertSee($this->employeeA->name);
    }

    public function test_folder_recap_filters_by_date_range_status_and_form_type_correctly(): void
    {
        $fpc = FormType::where('code', 'FPC')->firstOrFail();
        $fpi = FormType::where('code', 'FPI')->firstOrFail();

        $subDecApproved = FormSubmission::create([
            'document_number' => 'SLI/FPC/202612/9001',
            'form_type_id' => $fpc->id,
            'form_version' => 1,
            'user_id' => $this->employeeA->id,
            'submitter_name' => $this->employeeA->name,
            'submitter_employee_id' => $this->employeeA->employee_id,
            'title' => 'Cuti Desember Disetujui',
            'status' => FormSubmission::STATUS_COMPLETED,
            'submitted_at' => '2026-12-10 09:00:00',
        ]);

        $subNovRejected = FormSubmission::create([
            'document_number' => 'SLI/FPI/202611/9002',
            'form_type_id' => $fpi->id,
            'form_version' => 1,
            'user_id' => $this->employeeA->id,
            'submitter_name' => $this->employeeA->name,
            'submitter_employee_id' => $this->employeeA->employee_id,
            'title' => 'Izin November Ditolak',
            'status' => FormSubmission::STATUS_REJECTED,
            'submitted_at' => '2026-11-15 10:00:00',
        ]);

        FormSubmission::create([
            'document_number' => 'SLI/FPC/202612/9003',
            'form_type_id' => $fpc->id,
            'form_version' => 1,
            'user_id' => $this->employeeB->id,
            'submitter_name' => $this->employeeB->name,
            'submitter_employee_id' => $this->employeeB->employee_id,
            'title' => 'Cuti Pegawai B',
            'status' => FormSubmission::STATUS_WAITING_APPROVAL,
            'submitted_at' => '2026-12-11 10:00:00',
        ]);

        // Search Employee A folder and filter by FPI + Rejected + Nov 2026
        $this->actingAs($this->hr)
            ->get(route('recap.index', [
                'search' => $this->employeeA->employee_id,
                'form_type_id' => $fpi->id,
                'status' => FormSubmission::STATUS_REJECTED,
                'date_from' => '2026-11-01',
                'date_to' => '2026-11-30',
            ]))
            ->assertOk()
            ->assertSee($this->employeeA->name)
            ->assertSee('1 Dok')
            ->assertDontSee($this->employeeB->name);

        // Inside Employee A folder filtered to December 2026 + approved_group
        $this->actingAs($this->hr)
            ->get(route('recap.show', [
                'employee' => $this->employeeA->id,
                'date_from' => '2026-12-01',
                'date_to' => '2026-12-31',
                'status' => 'approved_group',
            ]))
            ->assertOk()
            ->assertSee('Cuti Desember Disetujui')
            ->assertDontSee('Izin November Ditolak');

        // Inside Employee A folder unfiltered shows both FPC & FPI documents
        $this->actingAs($this->hr)
            ->get(route('recap.show', $this->employeeA->id))
            ->assertOk()
            ->assertSee('Cuti Desember Disetujui')
            ->assertSee('Izin November Ditolak');

        // HR opening submission detail from folder succeeds
        $this->actingAs($this->hr)
            ->get(route('submissions.show', $subDecApproved->id))
            ->assertOk()
            ->assertSee($subDecApproved->document_number);

        $this->actingAs($this->hr)
            ->get(route('submissions.show', $subNovRejected->id))
            ->assertOk();
    }
}

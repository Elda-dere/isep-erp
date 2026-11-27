<?php

namespace Tests\Feature\Attendance;

use App\Models\AttendanceAdjustment;
use App\Models\AttendanceRecord;
use App\Models\CompanyAttendanceSetting;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Position;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AdminAttendanceTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $employeeUser;
    private Employee $employee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(PermissionSeeder::class);
        $this->seed(RoleSeeder::class);

        CompanyAttendanceSetting::current();

        $this->admin = User::factory()->create();
        $this->admin->roles()->attach(Role::where('name', 'Administrator')->firstOrFail()->id);

        $dept = Department::create(['name' => 'Sales']);
        $pos = Position::create(['department_id' => $dept->id, 'title' => 'Sales Rep']);

        $this->employeeUser = User::factory()->create();
        $this->employeeUser->roles()->attach(Role::where('name', 'Employee')->firstOrFail()->id);

        $this->employee = Employee::create([
            'user_id' => $this->employeeUser->id,
            'position_id' => $pos->id,
            'employee_number' => 'EMP-0010',
            'first_name' => 'Birtukan',
            'last_name' => 'Mideksa',
            'phone' => '+251911000000',
            'hire_date' => '2026-01-01',
            'employment_status' => 'active',
        ]);
    }

    public function test_admin_can_access_attendance_overview(): void
    {
        $response = $this->actingAs($this->admin)->get('/admin/attendance');
        $response->assertOk();
    }

    public function test_employee_cannot_access_admin_attendance(): void
    {
        $response = $this->actingAs($this->employeeUser)->get('/admin/attendance');
        $response->assertForbidden();
    }

    public function test_employee_cannot_access_reception_qr_display(): void
    {
        $response = $this->actingAs($this->employeeUser)->get('/admin/attendance/qr-display');
        $response->assertForbidden();
    }

    public function test_admin_can_adjust_attendance_record_with_audit_trail(): void
    {
        $record = AttendanceRecord::create([
            'employee_id' => $this->employee->id,
            'attendance_date' => '2026-11-20',
            'check_in_at' => Carbon::parse('2026-11-20 06:15:00', 'UTC'),
            'check_out_at' => null,
            'status' => 'present',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->actingAs($this->admin)->post('/admin/attendance/adjustments', [
            'record_id' => $record->id,
            'check_in_time' => '09:00',
            'check_out_time' => '17:30',
            'status' => 'present',
            'reason' => 'Reception internet was disconnected; card verified by supervisor.',
        ]);

        $response->assertRedirect();

        $this->assertDatabaseHas('attendance_adjustments', [
            'attendance_record_id' => $record->id,
            'modified_by' => $this->admin->id,
            'reason' => 'Reception internet was disconnected; card verified by supervisor.',
        ]);

        $fresh = $record->fresh();
        $this->assertNotNull($fresh->check_out_at);
        $this->assertEquals('manual_correction', $fresh->verification_method);
    }
}

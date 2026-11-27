<?php

namespace Tests\Feature\Attendance;

use App\Models\AttendanceRecord;
use App\Models\CompanyAttendanceSetting;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Position;
use App\Models\Role;
use App\Models\User;
use App\Services\AttendanceQrService;
use App\Services\AttendanceService;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class EmployeeAttendanceLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private AttendanceService $attendanceService;
    private AttendanceQrService $qrService;
    private Employee $employee;
    private User $user;
    private CompanyAttendanceSetting $setting;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(PermissionSeeder::class);
        $this->seed(RoleSeeder::class);

        $this->attendanceService = new AttendanceService();
        $this->qrService = new AttendanceQrService();

        // Setup company setting at Addis Ababa center (9.0300, 38.7400) with 100m radius
        $this->setting = CompanyAttendanceSetting::current();
        $this->setting->update([
            'latitude' => 9.0300000,
            'longitude' => 38.7400000,
            'allowed_radius' => 100,
            'working_start_time' => '08:30:00',
            'working_end_time' => '17:30:00',
            'late_grace_period' => 10,
            'require_gps' => true,
            'require_network' => false,
            'is_active' => true,
        ]);

        $dept = Department::create(['name' => 'Engineering']);
        $pos = Position::create(['department_id' => $dept->id, 'title' => 'Software Engineer']);

        $this->user = User::factory()->create();
        $this->user->roles()->attach(Role::where('name', 'Employee')->firstOrFail()->id);

        $this->employee = Employee::create([
            'user_id' => $this->user->id,
            'position_id' => $pos->id,
            'employee_number' => 'EMP-0099',
            'first_name' => 'Almaz',
            'last_name' => 'Kebede',
            'phone' => '+251911223344',
            'hire_date' => '2026-01-01',
            'employment_status' => 'active',
        ]);
    }

    public function test_employee_can_check_in_within_geofence(): void
    {
        // 05:15 UTC is 08:15 in Addis Ababa (before 08:30 start time)
        $this->travelTo(Carbon::parse('2026-10-30 05:15:00', 'UTC'));

        $qr = $this->qrService->generateSession();

        // Coordinates within 20 meters of office
        $result = $this->attendanceService->recordMobileAttendance(
            $this->employee,
            $qr['token'],
            9.0301000,
            38.7400500,
            10.0,
            '127.0.0.1',
            'Mozilla/5.0 iPhone'
        );

        $this->assertTrue($result['ok']);
        $this->assertEquals('check_in', $result['type']);
        $this->assertEquals('present', $result['status']);

        $this->assertDatabaseHas('attendance_records', [
            'employee_id' => $this->employee->id,
            'status' => 'present',
            'verification_method' => 'reception_qr_gps',
        ]);
    }

    public function test_late_status_calculated_after_grace_period(): void
    {
        // 05:45 UTC is 08:45 in Addis Ababa (08:30 start + 10m grace = 08:40 deadline)
        $this->travelTo(Carbon::parse('2026-10-30 05:45:00', 'UTC'));

        $qr = $this->qrService->generateSession();

        $result = $this->attendanceService->recordMobileAttendance(
            $this->employee,
            $qr['token'],
            9.0300000,
            38.7400000,
            5.0,
            '127.0.0.1',
            'Mozilla/5.0'
        );

        $this->assertTrue($result['ok']);
        $this->assertEquals('late', $result['status']);

        $this->assertDatabaseHas('attendance_records', [
            'employee_id' => $this->employee->id,
            'status' => 'late',
        ]);
    }

    public function test_check_in_rejected_when_outside_geofence(): void
    {
        $this->travelTo(Carbon::parse('2026-10-30 05:15:00', 'UTC'));
        $qr = $this->qrService->generateSession();

        // 1.5 km away (9.0450, 38.7400)
        $result = $this->attendanceService->recordMobileAttendance(
            $this->employee,
            $qr['token'],
            9.0450000,
            38.7400000,
            10.0,
            '127.0.0.1',
            'Mozilla/5.0'
        );

        $this->assertFalse($result['ok']);
        $this->assertEquals('location_failed', $result['code']);
        $this->assertStringContainsString('outside the company\'s allowed perimeter', $result['message']);

        $this->assertDatabaseMissing('attendance_records', [
            'employee_id' => $this->employee->id,
        ]);
    }

    public function test_employee_can_check_out_and_duration_calculated(): void
    {
        // Check in at 05:00 UTC (08:00 Addis)
        $this->travelTo(Carbon::parse('2026-10-30 05:00:00', 'UTC'));
        $qr1 = $this->qrService->generateSession();
        $this->attendanceService->recordMobileAttendance(
            $this->employee,
            $qr1['token'],
            9.0300000,
            38.7400000,
            5.0,
            '127.0.0.1',
            'Mozilla/5.0'
        );

        // Fast forward 8 hours to 13:00 UTC (16:00 Addis)
        $this->travelTo(Carbon::parse('2026-10-30 13:00:00', 'UTC'));
        $qr2 = $this->qrService->generateSession();

        $result = $this->attendanceService->recordMobileAttendance(
            $this->employee,
            $qr2['token'],
            9.0300000,
            38.7400000,
            5.0,
            '127.0.0.1',
            'Mozilla/5.0'
        );

        $this->assertTrue($result['ok']);
        $this->assertEquals('check_out', $result['type']);
        $this->assertEquals('8h 0m', $result['duration']);

        $record = AttendanceRecord::where('employee_id', $this->employee->id)->first();
        $this->assertNotNull($record->check_out_at);
        $this->assertEquals(480, $record->working_duration_minutes);
    }

    public function test_double_check_out_rejected(): void
    {
        $this->travelTo(Carbon::parse('2026-10-30 05:00:00', 'UTC'));
        $qr1 = $this->qrService->generateSession();
        $this->attendanceService->recordMobileAttendance(
            $this->employee,
            $qr1['token'],
            9.0300000,
            38.7400000,
            5.0,
            '127.0.0.1',
            'Mozilla/5.0'
        );

        $this->travelTo(Carbon::parse('2026-10-30 13:00:00', 'UTC'));
        $qr2 = $this->qrService->generateSession();
        $this->attendanceService->recordMobileAttendance(
            $this->employee,
            $qr2['token'],
            9.0300000,
            38.7400000,
            5.0,
            '127.0.0.1',
            'Mozilla/5.0'
        );

        // Attempt second check-out
        $qr3 = $this->qrService->generateSession();
        $result = $this->attendanceService->recordMobileAttendance(
            $this->employee,
            $qr3['token'],
            9.0300000,
            38.7400000,
            5.0,
            '127.0.0.1',
            'Mozilla/5.0'
        );

        $this->assertFalse($result['ok']);
        $this->assertEquals('already_completed', $result['code']);
    }
}

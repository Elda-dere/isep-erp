<?php

namespace App\Http\Controllers\Employee;

use App\Models\AttendanceRecord;
use App\Models\CompanyAttendanceSetting;
use App\Models\Employee;
use App\Services\AttendanceService;
use App\Support\AttendanceFormat;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class EmployeeAttendanceController
{
    public function __construct(protected AttendanceService $attendanceService) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $employee = Employee::query()
            ->with(['position.department'])
            ->where('user_id', $user->id)
            ->first();

        $settings = CompanyAttendanceSetting::current();
        $zone = $settings->timezone ?: config('erp.timezone', 'Africa/Addis_Ababa');
        $today = now()->setTimezone($zone)->toDateString();

        $todayRecord = null;
        $recentRecords = [];

        if ($employee) {
            $record = AttendanceRecord::query()
                ->where('employee_id', $employee->id)
                ->where('attendance_date', $today)
                ->first();

            if ($record) {
                $duration = null;
                $durationMinutes = $record->working_duration_minutes;
                if ($record->check_in_at && $record->check_out_at) {
                    $duration = AttendanceFormat::worked($record->check_in_at, $record->check_out_at);
                    if (! $durationMinutes) {
                        $durationMinutes = max(1, intdiv($record->check_out_at->getTimestamp() - $record->check_in_at->getTimestamp(), 60));
                    }
                } elseif ($record->working_duration_minutes) {
                    $h = intdiv($record->working_duration_minutes, 60);
                    $m = $record->working_duration_minutes % 60;
                    $duration = $h > 0 ? "{$h}h {$m}m" : "{$m}m";
                }

                $todayRecord = [
                    'id' => $record->id,
                    'status' => $record->status,
                    'check_in' => $record->check_in_at ? $record->check_in_at->setTimezone($zone)->format('h:i A') : null,
                    'check_out' => $record->check_out_at ? $record->check_out_at->setTimezone($zone)->format('h:i A') : null,
                    'duration' => $duration,
                    'duration_minutes' => $durationMinutes,
                    'is_checked_in' => $record->check_in_at !== null,
                    'is_checked_out' => $record->check_out_at !== null,
                ];
            }

            $recentRecords = AttendanceRecord::query()
                ->where('employee_id', $employee->id)
                ->orderByDesc('attendance_date')
                ->take(7)
                ->get()
                ->map(fn (AttendanceRecord $r) => [
                    'id' => $r->id,
                    'date' => $r->attendance_date->format('M j, Y'),
                    'day' => $r->attendance_date->format('l'),
                    'check_in' => $r->check_in_at ? $r->check_in_at->setTimezone($zone)->format('h:i A') : '—',
                    'check_out' => $r->check_out_at ? $r->check_out_at->setTimezone($zone)->format('h:i A') : '—',
                    'status' => $r->status,
                    'duration' => AttendanceFormat::worked($r->check_in_at, $r->check_out_at) ?? ($r->working_duration_minutes ? intdiv($r->working_duration_minutes, 60).'h '.($r->working_duration_minutes % 60).'m' : '—'),
                    'duration_minutes' => $r->working_duration_minutes,
                ]);
        }

        return Inertia::render('Employee/Attendance/Index', [
            'employee' => $employee ? [
                'id' => $employee->id,
                'name' => $employee->fullName(),
                'number' => $employee->employee_number,
                'status' => $employee->employment_status,
                'department' => $employee->position?->department?->name ?? 'Staff',
                'position' => $employee->position?->title ?? 'Staff',
            ] : null,
            'todayRecord' => $todayRecord,
            'recentRecords' => $recentRecords,
            'companyLocation' => [
                'name' => $settings->company_name,
                'latitude' => (float) $settings->latitude,
                'longitude' => (float) $settings->longitude,
                'allowed_radius' => (int) $settings->allowed_radius,
                'require_gps' => (bool) $settings->require_gps,
                'working_start_time' => substr($settings->working_start_time, 0, 5),
            ],
            'todayDate' => now()->setTimezone($zone)->format('l, F j, Y'),
        ]);
    }

    public function history(Request $request): Response
    {
        $user = $request->user();
        $employee = Employee::query()->where('user_id', $user->id)->firstOrFail();

        $settings = CompanyAttendanceSetting::current();
        $zone = $settings->timezone ?: config('erp.timezone', 'Africa/Addis_Ababa');

        $records = AttendanceRecord::query()
            ->where('employee_id', $employee->id)
            ->orderByDesc('attendance_date')
            ->paginate(15)
            ->withQueryString();

        $records->through(fn (AttendanceRecord $r) => [
            'id' => $r->id,
            'date' => $r->attendance_date->format('M j, Y'),
            'day' => $r->attendance_date->format('l'),
            'check_in' => $r->check_in_at ? $r->check_in_at->setTimezone($zone)->format('h:i A') : '—',
            'check_out' => $r->check_out_at ? $r->check_out_at->setTimezone($zone)->format('h:i A') : '—',
            'status' => $r->status,
            'duration' => $r->working_duration_minutes ? intdiv($r->working_duration_minutes, 60).'h '.($r->working_duration_minutes % 60).'m' : '—',
            'method' => $r->verification_method,
        ]);

        return Inertia::render('Employee/Attendance/History', [
            'records' => $records,
            'employee' => [
                'name' => $employee->fullName(),
                'number' => $employee->employee_number,
            ],
        ]);
    }

    public function record(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string'],
            'latitude' => ['required', 'numeric'],
            'longitude' => ['required', 'numeric'],
            'accuracy' => ['nullable', 'numeric'],
        ]);

        $user = $request->user();
        $employee = Employee::query()->where('user_id', $user->id)->first();

        if (! $employee) {
            return response()->json([
                'ok' => false,
                'message' => 'Your user account is not linked to an employee profile. Please contact HR.',
            ], 403);
        }

        $result = $this->attendanceService->recordMobileAttendance(
            $employee,
            $validated['token'],
            (float) $validated['latitude'],
            (float) $validated['longitude'],
            isset($validated['accuracy']) ? (float) $validated['accuracy'] : null,
            (string) $request->ip(),
            $request->userAgent()
        );

        return response()->json($result, $result['ok'] ? 200 : 422);
    }
}

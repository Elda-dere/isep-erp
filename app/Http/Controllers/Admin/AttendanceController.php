<?php

namespace App\Http\Controllers\Admin;

use App\Models\AttendanceAdjustment;
use App\Models\AttendanceRecord;
use App\Models\CompanyAttendanceSetting;
use App\Models\Department;
use App\Models\Employee;
use App\Services\AuditLogger;
use App\Support\AttendanceFormat;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AttendanceController
{
    public function index(Request $request): Response
    {
        $settings = CompanyAttendanceSetting::current();
        $zone = $settings->timezone ?: config('erp.timezone', 'Africa/Addis_Ababa');
        $today = now()->setTimezone($zone)->toDateString();

        $activeEmployeesCount = Employee::query()->where('employment_status', 'active')->count();

        $todayRecords = AttendanceRecord::query()
            ->with(['employee.position.department'])
            ->where('attendance_date', $today)
            ->get();

        $checkedInCount = $todayRecords->count();
        $lateCount = $todayRecords->where('status', 'late')->count();
        $checkedOutCount = $todayRecords->whereNotNull('check_out_at')->count();
        $incompleteCount = $todayRecords->whereNull('check_out_at')->count();
        $absentCount = max(0, $activeEmployeesCount - $checkedInCount);

        // Recent check-in activities
        $recentActivity = $todayRecords
            ->sortByDesc(fn ($r) => $r->check_out_at ?? $r->check_in_at)
            ->take(8)
            ->values()
            ->map(fn (AttendanceRecord $r) => [
                'id' => $r->id,
                'employee_name' => $r->employee->fullName(),
                'employee_number' => $r->employee->employee_number,
                'department' => $r->employee->position?->department?->name ?? 'Staff',
                'check_in' => $r->check_in_at ? $r->check_in_at->setTimezone($zone)->format('h:i A') : '—',
                'check_out' => $r->check_out_at ? $r->check_out_at->setTimezone($zone)->format('h:i A') : null,
                'status' => $r->status,
                'verification_method' => $r->verification_method,
                'duration' => $r->working_duration_minutes ? intdiv($r->working_duration_minutes, 60).'h '.($r->working_duration_minutes % 60).'m' : 'In progress',
            ]);

        return Inertia::render('Admin/Attendance/Index', [
            'stats' => [
                'total_employees' => $activeEmployeesCount,
                'present_today' => $checkedInCount,
                'absent_today' => $absentCount,
                'late_today' => $lateCount,
                'checked_out' => $checkedOutCount,
                'incomplete' => $incompleteCount,
            ],
            'recentActivity' => $recentActivity,
            'companySettings' => [
                'company_name' => $settings->company_name,
                'allowed_radius' => $settings->allowed_radius,
                'working_start_time' => substr($settings->working_start_time, 0, 5),
                'working_end_time' => substr($settings->working_end_time, 0, 5),
                'late_grace_period' => $settings->late_grace_period,
                'timezone' => $zone,
            ],
            'today' => $today,
        ]);
    }

    public function records(Request $request): Response
    {
        $settings = CompanyAttendanceSetting::current();
        $zone = $settings->timezone ?: config('erp.timezone', 'Africa/Addis_Ababa');
        $today = now()->setTimezone($zone)->toDateString();

        $filters = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
            'search' => ['nullable', 'string', 'max:100'],
            'department' => ['nullable', 'integer'],
            'status' => ['nullable', 'string', 'in:present,late,incomplete,all'],
        ]);

        $selectedDate = $filters['date'] ?? $today;

        $query = AttendanceRecord::query()
            ->with(['employee.position.department', 'adjustments.modifier'])
            ->where('attendance_date', $selectedDate)
            ->when($filters['search'] ?? null, function ($q, $search) {
                $q->whereHas('employee', function ($empQ) use ($search) {
                    $empQ->where('first_name', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhere('employee_number', 'like', "%{$search}%");
                });
            })
            ->when($filters['department'] ?? null, function ($q, $depId) {
                $q->whereHas('employee.position', fn ($p) => $p->where('department_id', $depId));
            })
            ->when(($filters['status'] ?? null) && $filters['status'] !== 'all', function ($q, $status) {
                if ($status === 'incomplete') {
                    $q->whereNull('check_out_at');
                } else {
                    $q->where('status', $status);
                }
            })
            ->orderByDesc('check_in_at');

        $records = $query->paginate(20)->withQueryString();

        $records->through(function (AttendanceRecord $r) use ($zone) {
            $duration = '—';
            if ($r->working_duration_minutes) {
                $hrs = intdiv($r->working_duration_minutes, 60);
                $mins = $r->working_duration_minutes % 60;
                $duration = $hrs > 0 ? "{$hrs}h {$mins}m" : "{$mins}m";
            } elseif ($r->check_in_at && ! $r->check_out_at) {
                $duration = 'In progress';
            }

            return [
                'id' => $r->id,
                'employee_id' => $r->employee_id,
                'employee_name' => $r->employee->fullName(),
                'employee_number' => $r->employee->employee_number,
                'department' => $r->employee->position?->department?->name ?? 'General',
                'position' => $r->employee->position?->title ?? 'Staff',
                'date' => $r->attendance_date->format('Y-m-d'),
                'check_in' => $r->check_in_at ? $r->check_in_at->setTimezone($zone)->format('h:i A') : '—',
                'check_out' => $r->check_out_at ? $r->check_out_at->setTimezone($zone)->format('h:i A') : '—',
                'check_in_raw' => $r->check_in_at ? $r->check_in_at->setTimezone($zone)->format('H:i') : '',
                'check_out_raw' => $r->check_out_at ? $r->check_out_at->setTimezone($zone)->format('H:i') : '',
                'duration' => $duration,
                'status' => $r->status,
                'verification_method' => $r->verification_method,
                'gps_verified' => $r->check_in_latitude !== null,
                'accuracy' => $r->check_in_accuracy ? round($r->check_in_accuracy).'m' : null,
                'adjustments_count' => $r->adjustments->count(),
            ];
        });

        return Inertia::render('Admin/Attendance/Records', [
            'records' => $records,
            'departments' => Department::query()->orderBy('name')->get(['id', 'name']),
            'filters' => [
                'date' => $selectedDate,
                'search' => $filters['search'] ?? '',
                'department' => $filters['department'] ?? '',
                'status' => $filters['status'] ?? 'all',
            ],
            'today' => $today,
        ]);
    }

    public function adjust(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'record_id' => ['required', 'exists:attendance_records,id'],
            'check_in_time' => ['nullable', 'date_format:H:i'],
            'check_out_time' => ['nullable', 'date_format:H:i'],
            'status' => ['required', 'in:present,late'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $record = AttendanceRecord::findOrFail($validated['record_id']);
        $settings = CompanyAttendanceSetting::current();
        $zone = $settings->timezone ?: config('erp.timezone', 'Africa/Addis_Ababa');

        $oldValues = [
            'check_in_at' => $record->check_in_at?->toIso8601String(),
            'check_out_at' => $record->check_out_at?->toIso8601String(),
            'status' => $record->status,
            'working_duration_minutes' => $record->working_duration_minutes,
        ];

        $dateStr = $record->attendance_date->format('Y-m-d');
        $newCheckIn = $validated['check_in_time']
            ? now()->setTimezone($zone)->createFromFormat('Y-m-d H:i', "{$dateStr} {$validated['check_in_time']}", $zone)->utc()
            : $record->check_in_at;

        $newCheckOut = $validated['check_out_time']
            ? now()->setTimezone($zone)->createFromFormat('Y-m-d H:i', "{$dateStr} {$validated['check_out_time']}", $zone)->utc()
            : $record->check_out_at;

        $duration = null;
        if ($newCheckIn && $newCheckOut) {
            $duration = (int) max(1, round(($newCheckOut->getTimestamp() - $newCheckIn->getTimestamp()) / 60));
        }

        $record->update([
            'check_in_at' => $newCheckIn,
            'check_out_at' => $newCheckOut,
            'status' => $validated['status'],
            'working_duration_minutes' => $duration,
            'verification_method' => 'manual_correction',
            'updated_at' => now(),
        ]);

        $newValues = [
            'check_in_at' => $newCheckIn?->toIso8601String(),
            'check_out_at' => $newCheckOut?->toIso8601String(),
            'status' => $validated['status'],
            'working_duration_minutes' => $duration,
        ];

        AttendanceAdjustment::create([
            'attendance_record_id' => $record->id,
            'modified_by' => $request->user()->id,
            'previous_values' => $oldValues,
            'new_values' => $newValues,
            'reason' => $validated['reason'],
            'created_at' => now(),
        ]);

        AuditLogger::log('attendance.manual_adjustment', 'attendance_record', $record->id, $oldValues, [
            ...$newValues,
            'reason' => $validated['reason'],
        ]);

        return back()->with('success', 'Attendance record corrected successfully.');
    }
}

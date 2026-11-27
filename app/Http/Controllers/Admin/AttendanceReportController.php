<?php

namespace App\Http\Controllers\Admin;

use App\Models\AttendanceRecord;
use App\Models\CompanyAttendanceSetting;
use App\Models\Department;
use App\Models\Employee;
use App\Services\AuditLogger;
use App\Support\CsvSafe;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttendanceReportController
{
    private const EXPORT_HEADERS = [
        'Date',
        'Employee Number',
        'Employee Name',
        'Department',
        'Position',
        'Check-In Time',
        'Check-Out Time',
        'Duration (Minutes)',
        'Hours Worked',
        'Status',
        'Verification Method',
        'GPS Lat',
        'GPS Lon',
        'GPS Accuracy (m)',
    ];

    public function index(Request $request): Response
    {
        $settings = CompanyAttendanceSetting::current();
        $zone = $settings->timezone ?: config('erp.timezone', 'Africa/Addis_Ababa');
        $today = now()->setTimezone($zone)->toDateString();
        $firstOfMonth = now()->setTimezone($zone)->startOfMonth()->toDateString();

        $filters = $request->validate([
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d'],
            'department' => ['nullable', 'integer'],
        ]);

        $startDate = $filters['start_date'] ?? $firstOfMonth;
        $endDate = $filters['end_date'] ?? $today;

        $records = AttendanceRecord::query()
            ->with(['employee.position.department'])
            ->whereBetween('attendance_date', [$startDate, $endDate])
            ->when($filters['department'] ?? null, fn ($q, $d) => $q->whereHas('employee.position', fn ($p) => $p->where('department_id', $d)))
            ->get();

        $totalDays = $records->pluck('attendance_date')->unique()->count();
        $totalLate = $records->where('status', 'late')->count();
        $totalOnTime = $records->where('status', 'present')->count();
        $missingCheckOuts = $records->whereNull('check_out_at')->count();
        $totalMinutesWorked = $records->sum('working_duration_minutes');
        $totalHoursWorked = round($totalMinutesWorked / 60, 1);

        // Group by department summary
        $deptSummary = $records->groupBy(fn ($r) => $r->employee->position?->department?->name ?? 'Unassigned')
            ->map(fn ($group, $name) => [
                'department' => $name,
                'total_records' => $group->count(),
                'on_time' => $group->where('status', 'present')->count(),
                'late' => $group->where('status', 'late')->count(),
                'missing_out' => $group->whereNull('check_out_at')->count(),
                'hours_worked' => round($group->sum('working_duration_minutes') / 60, 1),
            ])
            ->values();

        return Inertia::render('Admin/Attendance/Reports', [
            'metrics' => [
                'total_records' => $records->count(),
                'total_on_time' => $totalOnTime,
                'total_late' => $totalLate,
                'missing_check_outs' => $missingCheckOuts,
                'total_hours_worked' => $totalHoursWorked,
                'unique_days' => $totalDays,
            ],
            'departmentSummaries' => $deptSummary,
            'departments' => Department::query()->orderBy('name')->get(['id', 'name']),
            'filters' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
                'department' => $filters['department'] ?? '',
            ],
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $settings = CompanyAttendanceSetting::current();
        $zone = $settings->timezone ?: config('erp.timezone', 'Africa/Addis_Ababa');

        $filters = $request->validate([
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d'],
            'department' => ['nullable', 'integer'],
        ]);

        $startDate = $filters['start_date'] ?? now()->setTimezone($zone)->startOfMonth()->toDateString();
        $endDate = $filters['end_date'] ?? now()->setTimezone($zone)->toDateString();

        $query = AttendanceRecord::query()
            ->with(['employee.position.department'])
            ->whereBetween('attendance_date', [$startDate, $endDate])
            ->when($filters['department'] ?? null, fn ($q, $d) => $q->whereHas('employee.position', fn ($p) => $p->where('department_id', $d)))
            ->orderBy('attendance_date')
            ->orderBy('employee_id');

        AuditLogger::log('attendance.report_exported', null, null, null, [
            'start_date' => $startDate,
            'end_date' => $endDate,
            'department' => $filters['department'] ?? null,
            'count' => (clone $query)->count(),
        ]);

        return response()->streamDownload(function () use ($query, $zone) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM
            fputcsv($out, self::EXPORT_HEADERS, ',', '"', '');

            $query->chunk(200, function ($records) use ($out, $zone) {
                foreach ($records as $r) {
                    $hours = $r->working_duration_minutes ? number_format($r->working_duration_minutes / 60, 2) : '0.00';
                    fputcsv($out, [
                        $r->attendance_date->format('Y-m-d'),
                        CsvSafe::cell($r->employee->employee_number),
                        CsvSafe::cell($r->employee->fullName()),
                        CsvSafe::cell($r->employee->position?->department?->name ?? 'Staff'),
                        CsvSafe::cell($r->employee->position?->title ?? 'Staff'),
                        $r->check_in_at ? $r->check_in_at->setTimezone($zone)->format('H:i:s') : '',
                        $r->check_out_at ? $r->check_out_at->setTimezone($zone)->format('H:i:s') : '',
                        $r->working_duration_minutes ?? '',
                        $hours,
                        $r->status,
                        $r->verification_method,
                        $r->check_in_latitude ?? '',
                        $r->check_in_longitude ?? '',
                        $r->check_in_accuracy ?? '',
                    ], ',', '"', '');
                }
            });

            fclose($out);
        }, "attendance-report-{$startDate}-to-{$endDate}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Models\CompanyAttendanceSetting;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AttendanceSettingsController
{
    public function index(): Response
    {
        $settings = CompanyAttendanceSetting::current();

        return Inertia::render('Admin/Attendance/Settings', [
            'settings' => [
                'id' => $settings->id,
                'company_name' => $settings->company_name,
                'latitude' => (float) $settings->latitude,
                'longitude' => (float) $settings->longitude,
                'allowed_radius' => (int) $settings->allowed_radius,
                'max_gps_accuracy' => (int) ($settings->max_gps_accuracy ?: 2500),
                'working_start_time' => substr($settings->working_start_time, 0, 5),
                'working_end_time' => substr($settings->working_end_time, 0, 5),
                'late_grace_period' => (int) $settings->late_grace_period,
                'timezone' => $settings->timezone,
                'qr_expiration_seconds' => (int) $settings->qr_expiration_seconds,
                'require_gps' => (bool) $settings->require_gps,
                'require_network' => (bool) $settings->require_network,
                'is_active' => (bool) $settings->is_active,
            ],
            'timezones' => [
                'Africa/Addis_Ababa',
                'Africa/Nairobi',
                'UTC',
                'Europe/London',
                'Asia/Dubai',
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'company_name' => ['required', 'string', 'max:150'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'allowed_radius' => ['required', 'integer', 'min:10', 'max:5000'],
            'max_gps_accuracy' => ['required', 'integer', 'min:50', 'max:5000'],
            'working_start_time' => ['required', 'date_format:H:i'],
            'working_end_time' => ['required', 'date_format:H:i'],
            'late_grace_period' => ['required', 'integer', 'min:0', 'max:120'],
            'timezone' => ['required', 'string', 'max:50'],
            'qr_expiration_seconds' => ['required', 'integer', 'min:10', 'max:300'],
            'require_gps' => ['required', 'boolean'],
            'require_network' => ['required', 'boolean'],
            'is_active' => ['required', 'boolean'],
        ]);

        $settings = CompanyAttendanceSetting::current();
        $old = $settings->toArray();

        $settings->update([
            ...$validated,
            'working_start_time' => $validated['working_start_time'].':00',
            'working_end_time' => $validated['working_end_time'].':00',
        ]);

        AuditLogger::log('attendance.settings_updated', 'company_attendance_setting', $settings->id, $old, $settings->toArray());

        return back()->with('success', 'Company attendance location and rules saved successfully.');
    }
}

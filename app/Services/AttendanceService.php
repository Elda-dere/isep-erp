<?php

namespace App\Services;

use App\Models\ApprovedNetwork;
use App\Models\AttendanceEvent;
use App\Models\AttendanceRecord;
use App\Models\CompanyAttendanceSetting;
use App\Models\Employee;
use App\Models\QrCode;
use App\Support\AttendanceFormat;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class AttendanceService
{
    /** One distinct message for every way a scan can fail (ATT-03). */
    public const MESSAGES = [
        'unknown_token' => 'This code is not recognised. Ask the employee to refresh their code.',
        'expired' => 'This code has expired. Ask the employee to show a fresh code.',
        'revoked' => 'This code was already used or cancelled. Ask the employee for a fresh code.',
        'employee_inactive' => 'This employee cannot check in right now. Please contact HR.',
        'outside_network' => 'This scanner is not on an approved network.',
        'too_soon' => 'You scanned a moment ago. Please wait before scanning again.',
        'already_completed' => 'You have already checked in and checked out for today.',
        'mode_disabled' => 'This attendance capture mode is currently disabled in settings.',
        'location_failed' => 'GPS verification failed. You are outside the registered company perimeter.',
        'qr_invalid' => 'The scanned QR code is expired, invalid, or deactivated.',
    ];

    public function __construct(
        protected AttendanceLocationService $locationService = new AttendanceLocationService,
        protected AttendanceQrService $qrService = new AttendanceQrService
    ) {}

    /**
     * Process mobile smartphone check-in or check-out scanning the reception QR code.
     *
     * @return array{ok: bool, type: string, code: string, message: string, employee?: string, time?: string, duration?: string, status?: string, record_id?: int}
     */
    public function recordMobileAttendance(
        Employee $employee,
        string $token,
        float $latitude,
        float $longitude,
        ?float $accuracy,
        string $ip,
        ?string $userAgent
    ): array {
        if ($employee->employment_status !== 'active') {
            return $this->reject('employee_inactive', $employee->id);
        }

        $settings = CompanyAttendanceSetting::current();
        if (! $settings->is_active) {
            return $this->reject('mode_disabled', $employee->id);
        }

        // 1. Verify QR token
        $qrValidation = $this->qrService->validateToken($token);
        if (! $qrValidation['valid']) {
            AuditLogger::log('attendance.scan_rejected', 'employee', $employee->id, null, [
                'reason' => 'qr_invalid',
                'detail' => $qrValidation['message'],
            ]);

            return [
                'ok' => false,
                'type' => 'error',
                'code' => 'qr_invalid',
                'message' => $qrValidation['message'],
            ];
        }
        $qrSession = $qrValidation['session'];

        // 2. Optional approved network check if enabled
        if ($settings->require_network && ! ApprovedNetwork::allows($ip)) {
            return $this->reject('outside_network', $employee->id);
        }

        // 3. Verify Geolocation coordinates against company location
        $locationCheck = $this->locationService->verifyLocation($latitude, $longitude, $accuracy, $settings);
        if (! $locationCheck['valid']) {
            AuditLogger::log('attendance.scan_rejected', 'employee', $employee->id, null, [
                'reason' => 'location_failed',
                'detail' => $locationCheck['message'],
                'distance_meters' => $locationCheck['distance'],
                'accuracy_meters' => $accuracy,
            ]);

            return [
                'ok' => false,
                'type' => 'error',
                'code' => 'location_failed',
                'message' => $locationCheck['message'],
            ];
        }

        // 4. Atomic record check-in / check-out state machine
        return DB::transaction(function () use ($employee, $qrSession, $latitude, $longitude, $accuracy, $settings, $ip, $userAgent) {
            $now = now();
            $zone = $settings->timezone ?: config('erp.timezone', 'Africa/Addis_Ababa');
            $today = $now->copy()->setTimezone($zone)->toDateString();

            // Lock today's record for this employee to prevent double submits
            $record = AttendanceRecord::query()
                ->where('employee_id', $employee->id)
                ->where('attendance_date', $today)
                ->lockForUpdate()
                ->first();

            // ── CHECK-IN ──
            if (! $record) {
                $status = $this->calculateStatus($now, $settings);

                $record = AttendanceRecord::create([
                    'employee_id' => $employee->id,
                    'attendance_date' => $today,
                    'check_in_at' => $now,
                    'check_in_latitude' => $latitude,
                    'check_in_longitude' => $longitude,
                    'check_in_accuracy' => $accuracy,
                    'check_in_qr_session_id' => $qrSession?->id,
                    'check_out_at' => null,
                    'status' => $status,
                    'verification_method' => 'reception_qr_gps',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                $this->event($record, AttendanceEvent::CHECK_IN, $now, $ip, $userAgent);

                AuditLogger::log('attendance.check_in', 'attendance_record', $record->id, null, [
                    'employee_id' => $employee->id,
                    'attendance_date' => $today,
                    'time' => $now->toIso8601String(),
                    'status' => $status,
                    'distance_meters' => $this->locationService->calculateDistance($latitude, $longitude, $settings->latitude, $settings->longitude),
                ]);

                $timeFormatted = $now->copy()->setTimezone($zone)->format('h:i A');

                return [
                    'ok' => true,
                    'type' => 'check_in',
                    'code' => 'checked_in',
                    'status' => $status,
                    'message' => "Welcome, {$employee->first_name}! Your check-in was recorded at {$timeFormatted} ({$status}).",
                    'employee' => $employee->fullName(),
                    'time' => $timeFormatted,
                    'record_id' => $record->id,
                ];
            }

            // ── ALREADY CHECKED OUT ──
            if ($record->check_out_at !== null) {
                return [
                    'ok' => false,
                    'type' => 'already_completed',
                    'code' => 'already_completed',
                    'message' => 'You have already checked out for today. Both check-in and check-out are complete.',
                ];
            }

            // ── TOO SOON ──
            $gap = $now->getTimestamp() - $record->check_in_at->getTimestamp();
            if ($gap < $this->minimumGap()) {
                return [
                    'ok' => false,
                    'type' => 'too_soon',
                    'code' => 'too_soon',
                    'message' => 'Check-in was just recorded. Please wait a moment before checking out.',
                ];
            }

            // ── CHECK-OUT ──
            $minutesWorked = (int) max(1, intdiv($gap, 60));
            $hours = intdiv($minutesWorked, 60);
            $mins = $minutesWorked % 60;
            $durationFormatted = $hours > 0 ? "{$hours}h {$mins}m" : "{$mins}m";

            $record->update([
                'check_out_at' => $now,
                'check_out_latitude' => $latitude,
                'check_out_longitude' => $longitude,
                'check_out_accuracy' => $accuracy,
                'check_out_qr_session_id' => $qrSession?->id,
                'working_duration_minutes' => $minutesWorked,
                'updated_at' => $now,
            ]);

            $this->event($record, AttendanceEvent::CHECK_OUT, $now, $ip, $userAgent);

            AuditLogger::log('attendance.check_out', 'attendance_record', $record->id, null, [
                'employee_id' => $employee->id,
                'attendance_date' => $today,
                'time' => $now->toIso8601String(),
                'duration_minutes' => $minutesWorked,
            ]);

            $timeFormatted = $now->copy()->setTimezone($zone)->format('h:i A');

            return [
                'ok' => true,
                'type' => 'check_out',
                'code' => 'checked_out',
                'status' => $record->status,
                'message' => "Goodbye, {$employee->first_name}! Your check-out was recorded at {$timeFormatted}. Shift duration: {$durationFormatted} ({$minutesWorked} minutes).",
                'employee' => $employee->fullName(),
                'time' => $timeFormatted,
                'duration' => $durationFormatted,
                'duration_minutes' => $minutesWorked,
                'record_id' => $record->id,
            ];
        });
    }

    /**
     * Calculate whether arrival is on time ("present") or "late".
     */
    public function calculateStatus(Carbon $at, ?CompanyAttendanceSetting $settings = null): string
    {
        if ($settings !== null) {
            $startTime = (string) $settings->working_start_time;
            $graceMinutes = (int) $settings->late_grace_period;
            $zone = $settings->timezone ?: config('erp.timezone', 'Africa/Addis_Ababa');
        } else {
            $startTime = (string) config('attendance.start_time');
            $graceMinutes = (int) config('attendance.grace_minutes', 0);
            $zone = config('erp.timezone', 'Africa/Addis_Ababa');
        }

        if (! preg_match('/^([01]?\d|2[0-3]):([0-5]\d)/', $startTime, $parts)) {
            return 'present';
        }

        $localTime = $at->copy()->setTimezone($zone);
        $deadline = $localTime->copy()
            ->setTime((int) $parts[1], (int) $parts[2], 0)
            ->addMinutes(max(0, $graceMinutes));

        return $localTime->gt($deadline) ? 'late' : 'present';
    }

    /**
     * Backward-compatible scanner method for kiosk QR codes.
     */
    public function scan(string $token, string $ip, ?string $userAgent): array
    {
        $hash = QrTokenService::hash($token);

        return DB::transaction(function () use ($hash, $ip, $userAgent) {
            $now = now();

            $code = QrCode::query()->where('token_hash', $hash)->lockForUpdate()->first();

            if (! $code) {
                return $this->reject('unknown_token', null);
            }

            if ($code->expires_at->lte($now)) {
                return $this->reject('expired', $code->employee_id);
            }

            if ($code->revoked_at !== null) {
                return $this->reject('revoked', $code->employee_id);
            }

            $employee = Employee::query()->whereKey($code->employee_id)->lockForUpdate()->firstOrFail();

            if ($employee->employment_status !== 'active') {
                return $this->reject('employee_inactive', $employee->id);
            }

            if (! ApprovedNetwork::allows($ip)) {
                return $this->reject('outside_network', $employee->id);
            }

            $today = $now->copy()->setTimezone(config('erp.timezone'))->toDateString();

            $record = AttendanceRecord::query()
                ->where('employee_id', $employee->id)
                ->where('attendance_date', $today)
                ->lockForUpdate()
                ->first();

            if (! $record) {
                $record = AttendanceRecord::create([
                    'employee_id' => $employee->id,
                    'attendance_date' => $today,
                    'check_in_at' => $now,
                    'check_out_at' => null,
                    'status' => $this->statusFor($now),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                $this->event($record, AttendanceEvent::CHECK_IN, $now, $ip, $userAgent);
                $code->update(['revoked_at' => $now]);

                return $this->success('check_in', $employee, $now);
            }

            if ($record->check_out_at !== null) {
                return $this->reject('already_completed', $employee->id);
            }

            $gap = $now->getTimestamp() - $record->check_in_at->getTimestamp();

            if ($gap < $this->minimumGap()) {
                return $this->reject('too_soon', $employee->id);
            }

            $minutesWorked = (int) max(1, round($gap / 60));
            $record->update([
                'check_out_at' => $now,
                'working_duration_minutes' => $minutesWorked,
                'updated_at' => $now,
            ]);

            $this->event($record, AttendanceEvent::CHECK_OUT, $now, $ip, $userAgent);
            $code->update(['revoked_at' => $now]);

            return $this->success('check_out', $employee, $now);
        });
    }

    public function statusFor(Carbon $at): string
    {
        return $this->calculateStatus($at);
    }

    public function minimumGap(): int
    {
        return max(0, (int) config('attendance.minimum_gap_seconds', 60));
    }

    private function event(AttendanceRecord $record, string $type, Carbon $now, string $ip, ?string $userAgent): void
    {
        AttendanceEvent::create([
            'attendance_record_id' => $record->id,
            'event_type' => $type,
            'recorded_at' => $now,
            'ip_address' => $ip,
            'method' => 'qr',
            'device_info' => $userAgent === null ? null : mb_substr($userAgent, 0, 255),
        ]);
    }

    private function success(string $action, Employee $employee, Carbon $now): array
    {
        return [
            'ok' => true,
            'code' => $action,
            'message' => $action === 'check_in' ? 'Checked in' : 'Checked out',
            'employee' => $employee->fullName(),
            'number' => $employee->employee_number,
            'time' => $now->copy()->setTimezone(config('erp.timezone'))->format('H:i:s'),
        ];
    }

    private function reject(string $reason, ?int $employeeId): array
    {
        AuditLogger::log('attendance.scan_rejected', $employeeId === null ? null : 'employee', $employeeId, null, [
            'reason' => $reason,
        ]);

        return ['ok' => false, 'code' => $reason, 'message' => self::MESSAGES[$reason] ?? 'Scan rejected'];
    }
}

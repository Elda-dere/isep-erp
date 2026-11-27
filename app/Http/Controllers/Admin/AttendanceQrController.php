<?php

namespace App\Http\Controllers\Admin;

use App\Models\CompanyAttendanceSetting;
use App\Services\AttendanceQrService;
use App\Services\AuditLogger;
use App\Services\NetworkService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AttendanceQrController
{
    public function __construct(protected AttendanceQrService $qrService) {}

    public function show(Request $request): Response
    {
        $settings = CompanyAttendanceSetting::current();
        $sessionData = $this->qrService->getCurrentSession($request->user()->id);
        $network = NetworkService::detectLocalIps();

        return Inertia::render('Admin/Attendance/QrDisplay', [
            'session' => $sessionData,
            'company' => [
                'name' => $settings->company_name,
                'allowed_radius' => $settings->allowed_radius,
                'timezone' => $settings->timezone ?: config('erp.timezone', 'Africa/Addis_Ababa'),
                'expiration_seconds' => $settings->qr_expiration_seconds,
            ],
            'localIp' => $network['primary'],
            'availableIps' => $network['available'],
        ]);
    }

    public function current(Request $request): JsonResponse
    {
        $sessionData = $this->qrService->getCurrentSession($request->user()->id);

        return response()->json([
            'ok' => true,
            'token' => $sessionData['token'],
            'session_id' => $sessionData['session_id'],
            'expires_at' => $sessionData['expires_at'],
            'seconds_remaining' => $sessionData['seconds_remaining'],
            'is_active' => $sessionData['is_active'],
            'server_time' => now()->toIso8601String(),
        ]);
    }

    public function generateNew(Request $request): JsonResponse
    {
        $session = $this->qrService->generateSession($request->user()->id);

        AuditLogger::log('attendance.qr_session_rotated', 'attendance_qr_session', $session['session']->id, null, [
            'expires_at' => $session['expires_at']->toIso8601String(),
        ]);

        return response()->json([
            'ok' => true,
            'token' => $session['token'],
            'session_id' => $session['session']->id,
            'expires_at' => $session['expires_at']->toIso8601String(),
            'seconds_remaining' => $session['seconds_remaining'],
            'is_active' => true,
        ]);
    }

    public function deactivate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'session_id' => ['required', 'integer'],
        ]);

        $deactivated = $this->qrService->deactivateSession($validated['session_id']);

        if ($deactivated) {
            AuditLogger::log('attendance.qr_session_deactivated', 'attendance_qr_session', $validated['session_id']);
        }

        return response()->json([
            'ok' => $deactivated,
            'message' => $deactivated ? 'QR session invalidated.' : 'Session could not be deactivated.',
        ]);
    }
}

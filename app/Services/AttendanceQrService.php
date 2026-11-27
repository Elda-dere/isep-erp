<?php

namespace App\Services;

use App\Models\AttendanceQrSession;
use App\Models\CompanyAttendanceSetting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class AttendanceQrService
{
    /**
     * Generate a new unpredictable, high-entropy QR session.
     *
     * @return array{token: string, session: AttendanceQrSession, expires_at: Carbon, seconds_remaining: int}
     */
    public function generateSession(?int $userId = null): array
    {
        $settings = CompanyAttendanceSetting::current();
        $expirationSeconds = $settings->qr_expiration_seconds ?: 30;

        // 1. Generate 64-hex cryptographic random token
        $rawToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $rawToken);

        $now = now();
        $expiresAt = $now->copy()->addSeconds($expirationSeconds);

        return DB::transaction(function () use ($rawToken, $tokenHash, $userId, $expiresAt, $expirationSeconds) {
            // Invalidate older active sessions for cleaner rotation
            AttendanceQrSession::query()
                ->where('is_active', true)
                ->where('expires_at', '<=', now())
                ->update(['is_active' => false]);

            $session = AttendanceQrSession::create([
                'token_hash' => $tokenHash,
                'generated_by' => $userId,
                'expires_at' => $expiresAt,
                'is_active' => true,
            ]);

            return [
                'token' => $rawToken,
                'session' => $session,
                'expires_at' => $expiresAt,
                'seconds_remaining' => $expirationSeconds,
            ];
        });
    }

    /**
     * Retrieve the current valid session, or generate a fresh one if expired.
     *
     * @return array{token: string|null, session_id: int, expires_at: string, seconds_remaining: int, is_active: bool}
     */
    public function getCurrentSession(?int $userId = null): array
    {
        $now = now();

        $activeSession = AttendanceQrSession::query()
            ->where('is_active', true)
            ->where('expires_at', '>', $now)
            ->latest('id')
            ->first();

        // If no active session or expiring in less than 2 seconds, generate fresh session
        if (! $activeSession || $activeSession->expires_at->diffInSeconds($now) < 2) {
            $created = $this->generateSession($userId);

            return [
                'token' => $created['token'],
                'session_id' => $created['session']->id,
                'expires_at' => $created['expires_at']->toIso8601String(),
                'seconds_remaining' => $created['seconds_remaining'],
                'is_active' => true,
            ];
        }

        $secondsRemaining = max(0, $now->diffInSeconds($activeSession->expires_at, false));

        return [
            // Raw token cannot be recovered from hash; if caller asks for current, we generate fresh when needed
            'token' => null,
            'session_id' => $activeSession->id,
            'expires_at' => $activeSession->expires_at->toIso8601String(),
            'seconds_remaining' => (int) $secondsRemaining,
            'is_active' => true,
        ];
    }

    /**
     * Validate an incoming scanned QR token against active database sessions.
     *
     * @return array{valid: bool, session: ?AttendanceQrSession, message: string}
     */
    public function validateToken(string $rawToken): array
    {
        $token = trim($rawToken);

        // Check if token matches standard 64-char hex format
        if (preg_match('/([0-9a-f]{64})/i', $token, $matches)) {
            $token = strtolower($matches[1]);
        } else {
            return [
                'valid' => false,
                'session' => null,
                'message' => 'The scanned QR code is invalid or not recognized by the ERP.',
            ];
        }

        $tokenHash = hash('sha256', $token);
        $now = now();

        $session = AttendanceQrSession::query()
            ->where('token_hash', $tokenHash)
            ->first();

        if (! $session) {
            return [
                'valid' => false,
                'session' => null,
                'message' => 'Unrecognized attendance QR token. Please scan the current reception QR code.',
            ];
        }

        if (! $session->is_active) {
            return [
                'valid' => false,
                'session' => $session,
                'message' => 'This attendance QR session was deactivated. Please scan the refreshed code.',
            ];
        }

        if ($session->expires_at->lte($now)) {
            return [
                'valid' => false,
                'session' => $session,
                'message' => 'This QR code has expired (30-second rotation). Please scan the new code on the reception display.',
            ];
        }

        return [
            'valid' => true,
            'session' => $session,
            'message' => 'QR token is valid.',
        ];
    }

    /**
     * Deactivate a QR session immediately.
     */
    public function deactivateSession(int $sessionId): bool
    {
        $updated = AttendanceQrSession::query()
            ->whereKey($sessionId)
            ->update(['is_active' => false]);

        return $updated > 0;
    }
}

<?php

namespace App\Services;

use App\Models\CompanyAttendanceSetting;

class AttendanceLocationService
{
    /** Earth's mean radius in meters */
    public const EARTH_RADIUS_METERS = 6371000;

    /** Maximum allowed GPS accuracy radius in meters before rejecting as imprecise/coarse */
    public const MAX_ACCEPTABLE_ACCURACY_METERS = 250;

    /**
     * Calculate distance between two GPS coordinates using the Haversine formula.
     *
     * @return float Distance in meters
     */
    public function calculateDistance(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $latFrom = deg2rad($lat1);
        $lonFrom = deg2rad($lon1);
        $latTo = deg2rad($lat2);
        $lonTo = deg2rad($lon2);

        $latDelta = $latTo - $latFrom;
        $lonDelta = $lonTo - $lonFrom;

        $angle = 2 * asin(sqrt(pow(sin($latDelta / 2), 2) +
            cos($latFrom) * cos($latTo) * pow(sin($lonDelta / 2), 2)));

        return round($angle * self::EARTH_RADIUS_METERS, 2);
    }

    /**
     * Verify if the employee's submitted GPS coordinates are valid and within company allowed radius.
     *
     * @return array{valid: bool, distance: float, message: string}
     */
    public function verifyLocation(
        float $employeeLat,
        float $employeeLon,
        ?float $accuracy = null,
        ?CompanyAttendanceSetting $settings = null
    ): array {
        // 1. Validate coordinate range limits
        if ($employeeLat < -90 || $employeeLat > 90 || $employeeLon < -180 || $employeeLon > 180) {
            return [
                'valid' => false,
                'distance' => -1,
                'message' => 'Invalid GPS coordinates provided.',
            ];
        }

        try {
            $settings = $settings ?? CompanyAttendanceSetting::current();
        } catch (\Throwable) {
            $settings = null;
        }

        // 2. If GPS is not strictly required by policy, allow through
        if ($settings && ! $settings->require_gps) {
            return [
                'valid' => true,
                'distance' => 0,
                'message' => 'GPS verification bypassed per company attendance policy.',
            ];
        }

        // 3. Validate GPS accuracy if provided against configured threshold
        $maxAccuracy = $settings?->max_gps_accuracy ?: self::MAX_ACCEPTABLE_ACCURACY_METERS;
        try {
            if (! $settings && function_exists('app') && app()->bound('config')) {
                $maxAccuracy = (int) config('erp.attendance.max_accuracy_meters', self::MAX_ACCEPTABLE_ACCURACY_METERS);
            }
        } catch (\Throwable) {
            $maxAccuracy = self::MAX_ACCEPTABLE_ACCURACY_METERS;
        }
        if ($accuracy !== null && $accuracy > $maxAccuracy) {
            return [
                'valid' => false,
                'distance' => -1,
                'message' => "GPS accuracy is insufficient ({$accuracy}m, maximum allowed is {$maxAccuracy}m). Please enable 'Precise Location' in your browser/phone settings or adjust the accuracy threshold in Admin Settings.",
            ];
        }

        // 4. Compute Haversine distance
        $distance = $this->calculateDistance(
            $employeeLat,
            $employeeLon,
            $settings->latitude,
            $settings->longitude
        );

        $allowedRadius = (float) $settings->allowed_radius;

        // Tolerance buffer: if accuracy is modest (e.g. 20m), add half the accuracy tolerance (up to 30m max)
        $accuracyBuffer = $accuracy !== null ? min(30, max(0, $accuracy * 0.4)) : 0;
        $effectiveRadius = $allowedRadius + $accuracyBuffer;

        if ($distance > $effectiveRadius) {
            $diff = round($distance - $allowedRadius);
            return [
                'valid' => false,
                'distance' => $distance,
                'message' => "Location verification failed. You are {$diff}m outside the company's allowed perimeter ({$allowedRadius}m radius). Attendance must be recorded at {$settings->company_name}.",
            ];
        }

        return [
            'valid' => true,
            'distance' => $distance,
            'message' => 'Location verified successfully.',
        ];
    }
}

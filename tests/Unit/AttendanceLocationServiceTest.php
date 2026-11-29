<?php

namespace Tests\Unit;

use App\Models\CompanyAttendanceSetting;
use App\Services\AttendanceLocationService;
use PHPUnit\Framework\TestCase;

class AttendanceLocationServiceTest extends TestCase
{
    private AttendanceLocationService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new AttendanceLocationService();
    }

    public function test_haversine_calculates_distance_between_coordinates(): void
    {
        // Bole Medhanialem (9.0016, 38.7844) to Meskel Square (9.0108, 38.7618) ~ 2.69 km
        $distance = $this->service->calculateDistance(9.0016, 38.7844, 9.0108, 38.7618);

        $this->assertGreaterThan(2500, $distance);
        $this->assertLessThan(2900, $distance);
    }

    public function test_zero_distance_for_same_point(): void
    {
        $dist = $this->service->calculateDistance(9.0300, 38.7400, 9.0300, 38.7400);
        $this->assertEquals(0, $dist);
    }

    public function test_rejects_out_of_bound_coordinates(): void
    {
        $result = $this->service->verifyLocation(95.0, 38.0, 10);
        $this->assertFalse($result['valid']);
        $this->assertStringContainsString('Invalid GPS coordinates', $result['message']);

        $result2 = $this->service->verifyLocation(9.0, 190.0, 10);
        $this->assertFalse($result2['valid']);
        $this->assertStringContainsString('Invalid GPS coordinates', $result2['message']);
    }

    public function test_rejects_excessively_coarse_accuracy(): void
    {
        $result = $this->service->verifyLocation(9.0300, 38.7400, 1000);
        $this->assertFalse($result['valid']);
        $this->assertStringContainsString('GPS accuracy is insufficient', $result['message']);
    }
}

<?php

namespace Tests\Feature\Attendance;

use App\Models\AttendanceQrSession;
use App\Models\CompanyAttendanceSetting;
use App\Models\User;
use App\Services\AttendanceQrService;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttendanceQrSessionTest extends TestCase
{
    use RefreshDatabase;

    private AttendanceQrService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        $this->seed(RoleSeeder::class);

        $this->service = new AttendanceQrService();
    }

    public function test_generates_valid_rotating_qr_session(): void
    {
        $user = User::factory()->create();

        $generated = $this->service->generateSession($user->id);

        $this->assertNotEmpty($generated['token']);
        $this->assertEquals(64, strlen($generated['token']));
        $this->assertInstanceOf(AttendanceQrSession::class, $generated['session']);
        $this->assertTrue($generated['session']->is_active);
        $this->assertEquals(hash('sha256', $generated['token']), $generated['session']->token_hash);
    }

    public function test_validates_active_token(): void
    {
        $generated = $this->service->generateSession();

        $validation = $this->service->validateToken($generated['token']);

        $this->assertTrue($validation['valid']);
        $this->assertEquals($generated['session']->id, $validation['session']->id);
    }

    public function test_rejects_expired_qr_token(): void
    {
        $generated = $this->service->generateSession();

        // Fast forward 35 seconds (past the 30s limit)
        $this->travel(35)->seconds();

        $validation = $this->service->validateToken($generated['token']);

        $this->assertFalse($validation['valid']);
        $this->assertStringContainsString('expired', $validation['message']);
    }

    public function test_rejects_deactivated_session(): void
    {
        $generated = $this->service->generateSession();
        $this->service->deactivateSession($generated['session']->id);

        $validation = $this->service->validateToken($generated['token']);

        $this->assertFalse($validation['valid']);
        $this->assertStringContainsString('deactivated', $validation['message']);
    }

    public function test_rejects_random_fake_token(): void
    {
        $fakeToken = bin2hex(random_bytes(32));
        $validation = $this->service->validateToken($fakeToken);

        $this->assertFalse($validation['valid']);
        $this->assertStringContainsString('Unrecognized', $validation['message']);
    }
}

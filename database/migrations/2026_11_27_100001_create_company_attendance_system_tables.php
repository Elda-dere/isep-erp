<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('company_attendance_settings')) {
            Schema::create('company_attendance_settings', function (Blueprint $table) {
                $table->id();
                $table->string('company_name')->default('Headquarters');
                $table->decimal('latitude', 10, 7)->default(9.0300000);
                $table->decimal('longitude', 10, 7)->default(38.7400000);
                $table->unsignedInteger('allowed_radius')->default(100); // meters
                $table->string('working_start_time', 8)->default('08:30:00');
                $table->string('working_end_time', 8)->default('17:30:00');
                $table->unsignedSmallInteger('late_grace_period')->default(10); // minutes
                $table->string('timezone', 50)->default('Africa/Addis_Ababa');
                $table->unsignedSmallInteger('qr_expiration_seconds')->default(30);
                $table->boolean('require_gps')->default(true);
                $table->boolean('require_network')->default(false);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('attendance_qr_sessions')) {
            Schema::create('attendance_qr_sessions', function (Blueprint $table) {
                $table->id();
                $table->string('token_hash', 64)->unique();
                $table->foreignId('generated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->dateTime('expires_at')->index();
                $table->boolean('is_active')->default(true)->index();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('attendance_adjustments')) {
            Schema::create('attendance_adjustments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('attendance_record_id')->constrained('attendance_records')->cascadeOnDelete();
                $table->foreignId('modified_by')->constrained('users')->restrictOnDelete();
                $table->json('previous_values');
                $table->json('new_values');
                $table->string('reason', 500);
                $table->timestamp('created_at')->useCurrent();

                $table->index('attendance_record_id');
                $table->index('modified_by');
                $table->index('created_at');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_adjustments');
        Schema::dropIfExists('attendance_qr_sessions');
        Schema::dropIfExists('company_attendance_settings');
    }
};

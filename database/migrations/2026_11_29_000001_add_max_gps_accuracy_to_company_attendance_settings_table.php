<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('company_attendance_settings')) {
            Schema::table('company_attendance_settings', function (Blueprint $table) {
                if (! Schema::hasColumn('company_attendance_settings', 'max_gps_accuracy')) {
                    $table->unsignedInteger('max_gps_accuracy')->default(2500)->after('allowed_radius');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('company_attendance_settings')) {
            Schema::table('company_attendance_settings', function (Blueprint $table) {
                if (Schema::hasColumn('company_attendance_settings', 'max_gps_accuracy')) {
                    $table->dropColumn('max_gps_accuracy');
                }
            });
        }
    }
};

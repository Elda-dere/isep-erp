<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_records', function (Blueprint $table) {
            if (! Schema::hasColumn('attendance_records', 'check_in_latitude')) {
                $table->decimal('check_in_latitude', 10, 7)->nullable()->after('check_in_at');
                $table->decimal('check_in_longitude', 10, 7)->nullable()->after('check_in_latitude');
                $table->decimal('check_in_accuracy', 8, 2)->nullable()->after('check_in_longitude');
            }

            if (! Schema::hasColumn('attendance_records', 'check_out_latitude')) {
                $table->decimal('check_out_latitude', 10, 7)->nullable()->after('check_out_at');
                $table->decimal('check_out_longitude', 10, 7)->nullable()->after('check_out_latitude');
                $table->decimal('check_out_accuracy', 8, 2)->nullable()->after('check_out_longitude');
            }

            if (! Schema::hasColumn('attendance_records', 'check_in_qr_session_id')) {
                $table->foreignId('check_in_qr_session_id')->nullable()->after('check_in_accuracy')->constrained('attendance_qr_sessions')->nullOnDelete();
            }

            if (! Schema::hasColumn('attendance_records', 'check_out_qr_session_id')) {
                $table->foreignId('check_out_qr_session_id')->nullable()->after('check_out_accuracy')->constrained('attendance_qr_sessions')->nullOnDelete();
            }

            if (! Schema::hasColumn('attendance_records', 'verification_method')) {
                $table->string('verification_method', 50)->default('reception_qr_gps')->after('status');
            }

            if (! Schema::hasColumn('attendance_records', 'working_duration_minutes')) {
                $table->unsignedInteger('working_duration_minutes')->nullable()->after('verification_method');
            }

            if (! Schema::hasColumn('attendance_records', 'updated_at')) {
                $table->timestamp('updated_at')->nullable()->after('created_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('attendance_records', function (Blueprint $table) {
            $columnsToDrop = [];
            foreach ([
                'check_in_latitude',
                'check_in_longitude',
                'check_in_accuracy',
                'check_out_latitude',
                'check_out_longitude',
                'check_out_accuracy',
                'check_in_qr_session_id',
                'check_out_qr_session_id',
                'verification_method',
                'working_duration_minutes',
                'updated_at',
            ] as $col) {
                if (Schema::hasColumn('attendance_records', $col)) {
                    $columnsToDrop[] = $col;
                }
            }

            if (! empty($columnsToDrop)) {
                $table->dropColumn($columnsToDrop);
            }
        });
    }
};

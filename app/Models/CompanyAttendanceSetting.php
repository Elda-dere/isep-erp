<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CompanyAttendanceSetting extends Model
{
    protected $fillable = [
        'company_name',
        'latitude',
        'longitude',
        'allowed_radius',
        'max_gps_accuracy',
        'working_start_time',
        'working_end_time',
        'late_grace_period',
        'timezone',
        'qr_expiration_seconds',
        'require_gps',
        'require_network',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'allowed_radius' => 'integer',
            'max_gps_accuracy' => 'integer',
            'late_grace_period' => 'integer',
            'qr_expiration_seconds' => 'integer',
            'require_gps' => 'boolean',
            'require_network' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public static function current(): self
    {
        return static::query()->firstOrCreate(
            ['id' => 1],
            [
                'company_name' => 'Addis Ababa HQ',
                'latitude' => 9.0300000,
                'longitude' => 38.7400000,
                'allowed_radius' => 100,
                'max_gps_accuracy' => 2500,
                'working_start_time' => '08:30:00',
                'working_end_time' => '17:30:00',
                'late_grace_period' => 10,
                'timezone' => config('erp.timezone', 'Africa/Addis_Ababa'),
                'qr_expiration_seconds' => 30,
                'require_gps' => true,
                'require_network' => false,
                'is_active' => true,
            ]
        );
    }
}

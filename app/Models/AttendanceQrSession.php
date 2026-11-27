<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AttendanceQrSession extends Model
{
    protected $fillable = [
        'token_hash',
        'generated_by',
        'expires_at',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    public function generator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'generated_by');
    }

    public function checkInRecords(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class, 'check_in_qr_session_id');
    }

    public function checkOutRecords(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class, 'check_out_qr_session_id');
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    public function isValid(): bool
    {
        return $this->is_active && ! $this->isExpired();
    }
}

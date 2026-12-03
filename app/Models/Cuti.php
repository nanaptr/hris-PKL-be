<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Cuti extends Model
{
    use HasFactory;

    public const TYPE_TAHUNAN = 'tahunan';
    public const TYPE_SAKIT = 'sakit';
    public const TYPE_MELAHIRKAN = 'melahirkan';
    public const TYPES = [self::TYPE_TAHUNAN, self::TYPE_SAKIT, self::TYPE_MELAHIRKAN];

    protected $table = 'cuti';
    protected $fillable = [
        'id_karyawan',
        'judul',
        'tanggal_mulai_cuti',
        'tanggal_selesai_cuti',
        'keterangan',
        'status',
        'type',
        'days',
        'days_deducted',
        'attachment_path',
        'approval_stage',
        'head_approved_by',
        'head_approved_at',
        'head_notes',
        'approved_by',
        'approved_at',
        'approval_notes',
    ];

    protected $casts = [
        'tanggal_mulai_cuti' => 'date',
        'tanggal_selesai_cuti' => 'date',
        'approved_at' => 'datetime',
        'head_approved_at' => 'datetime',
    ];

    // Path surat dokter bersifat internal; akses lewat endpoint terotorisasi.
    protected $hidden = ['attachment_path'];
    protected $appends = ['has_attachment'];

    public function getHasAttachmentAttribute(): bool
    {
        return !empty($this->attributes['attachment_path'] ?? null);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'id_karyawan', 'id');
    }

    /** approved_by menyimpan users.id, sehingga relasi ke Employee lewat employees.user_id. */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'approved_by', 'user_id');
    }

    public function headApprover(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'head_approved_by', 'user_id');
    }

    /** Status yang dicatat di tabel attendances untuk hari cuti. */
    public function attendanceStatus(): string
    {
        return match ($this->type) {
            self::TYPE_SAKIT => 'sakit',
            self::TYPE_MELAHIRKAN => 'melahirkan',
            default => 'cuti',
        };
    }

    public function scopeVisibleTo($query, User $user)
    {
        return \App\Support\AccessScope::apply($query, $user, 'id_karyawan');
    }
}

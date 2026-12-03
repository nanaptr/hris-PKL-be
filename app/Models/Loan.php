<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Loan extends Model
{
    use HasFactory, \App\Models\Concerns\LogsActivity;

    protected $fillable = [
        'user_id',
        'title',
        'reason',
        'employee_name',
        'join_date',
        'position',
        'submission_date',
        'loan_type',
        'amount',
        'tenor',
        'disbursement_date',
        'notes',
        'status',
        'rejection_reason',
        'current_installment',
        'approved_installment',
        'other_deductions',
        'remaining_balance',
        'approved_amount',
        'hr_approval',
        'finance_approval',
        'cco_approval',
        'ceo_approval',
        'settled_at',
    ];

    protected $casts = [
        'settled_at' => 'datetime',
        'amount' => 'decimal:2',
        'approved_amount' => 'decimal:2',
        'remaining_balance' => 'decimal:2',
        'approved_installment' => 'decimal:2',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /** loans.user_id adalah users.id, jadi relasi ke Employee lewat employees.user_id. */
    public function employee()
    {
        return $this->belongsTo(Employee::class, 'user_id', 'user_id');
    }

    public function installments()
    {
        return $this->hasMany(LoanInstallment::class)->orderBy('sequence');
    }

    /** C-level menandatangani kontrak sebagai CEO atau CCO (kolom lama dipertahankan). */
    public function cLevelApproved(): bool
    {
        return $this->ceo_approval === 'approved' || $this->cco_approval === 'approved';
    }

    public function readyForCLevel(): bool
    {
        return $this->hr_approval === 'approved' && $this->finance_approval === 'approved';
    }
}

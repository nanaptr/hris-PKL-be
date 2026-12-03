<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LoanInstallment extends Model
{
    protected $fillable = ['loan_id', 'sequence', 'due_date', 'amount', 'paid_at', 'recorded_by', 'notes'];

    protected $casts = ['due_date' => 'date', 'paid_at' => 'datetime', 'amount' => 'decimal:2'];

    public function loan()
    {
        return $this->belongsTo(Loan::class);
    }
}

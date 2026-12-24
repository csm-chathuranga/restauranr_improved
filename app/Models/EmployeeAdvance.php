<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmployeeAdvance extends Model
{
    protected $fillable = [
        'branch_id',
        'employee_id',
        'advance_date',
        'amount',
        'recovered_amount',
        'payment_method',
        'reference',
        'notes',
        'user_id',
        'journal_entry_id',
    ];

    protected $casts = [
        'advance_date' => 'date',
        'amount' => 'float',
        'recovered_amount' => 'float',
    ];

    protected $appends = ['balance'];

    public function getBalanceAttribute(): float
    {
        return round($this->amount - $this->recovered_amount, 2);
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}

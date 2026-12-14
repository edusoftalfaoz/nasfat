<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FeePayment extends Model
{
    public const PENDING = 'pending';
    public const SUCCESS = 'success';
    public const FAILED = 'failed';
    public const REVERSED = 'reversed';

    public const METHODS = [
        'paystack' => 'Paystack (online)',
        'cash' => 'Cash',
        'bank_transfer' => 'Bank transfer',
        'pos' => 'POS',
        'cheque' => 'Cheque',
        'other' => 'Other',
    ];

    protected $fillable = [
        'student_fee_id', 'user_id', 'receipt_no', 'reference', 'amount', 'method', 'status', 'channel', 'gateway_reference',
        'payer_email', 'gateway_response', 'note', 'paid_on', 'paid_at', 'recorded_by', 'reversed_by', 'reversed_at', 'reversal_reason',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'gateway_response' => 'array',
        'paid_on' => 'date',
        'paid_at' => 'datetime',
        'reversed_at' => 'datetime',
    ];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(StudentFee::class, 'student_fee_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function isOnline(): bool
    {
        return $this->method === 'paystack';
    }
}

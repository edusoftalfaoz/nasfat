<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One student's bill for a term. */
class StudentFee extends Model
{
    public const UNPAID = 'unpaid';
    public const PARTIAL = 'partial';
    public const PAID = 'paid';
    public const CANCELLED = 'cancelled';

    protected $fillable = [
        'invoice_no', 'user_id', 'student_name', 'class_id', 'class_name', 'fee_structure_id', 'title', 'session', 'term',
        'subtotal', 'discount', 'total', 'amount_paid', 'status', 'due_date', 'allow_installments', 'min_installment',
        'notes', 'created_by', 'cancelled_at',
    ];

    protected $casts = [
        'subtotal' => 'decimal:2',
        'discount' => 'decimal:2',
        'total' => 'decimal:2',
        'amount_paid' => 'decimal:2',
        'min_installment' => 'decimal:2',
        'due_date' => 'date',
        'cancelled_at' => 'datetime',
        'allow_installments' => 'boolean',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function structure(): BelongsTo
    {
        return $this->belongsTo(FeeStructure::class, 'fee_structure_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(StudentFeeItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(FeePayment::class)->latest('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Amount still owed, in naira as a 2dp string. Never negative. */
    public function getBalanceAttribute(): string
    {
        return number_format(max(0, (float) $this->total - (float) $this->amount_paid), 2, '.', '');
    }

    public function isPayable(): bool
    {
        return in_array($this->status, [self::UNPAID, self::PARTIAL], true) && (float) $this->balance > 0;
    }

    public function isOverdue(): bool
    {
        return $this->isPayable() && $this->due_date && $this->due_date->isPast();
    }

    public function scopeOwnedBy(Builder $q, int $userId): Builder
    {
        return $q->where('user_id', $userId);
    }

    public function scopeOutstanding(Builder $q): Builder
    {
        return $q->whereIn('status', [self::UNPAID, self::PARTIAL]);
    }
}

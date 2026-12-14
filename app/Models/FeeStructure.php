<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FeeStructure extends Model
{
    protected $fillable = ['name', 'session', 'term', 'school_class_id', 'due_date', 'allow_installments', 'min_installment', 'is_active'];

    protected $casts = [
        'due_date' => 'date',
        'allow_installments' => 'boolean',
        'is_active' => 'boolean',
        'min_installment' => 'decimal:2',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(FeeStructureItem::class);
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(StudentFee::class);
    }

    public function total(): string
    {
        return number_format((float) $this->items->sum('amount'), 2, '.', '');
    }
}

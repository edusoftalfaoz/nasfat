<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ResultUpload extends Model
{
    protected $fillable = [
        'result_root_id',
        'file_path',
        'card_items',
        'subject_id',
        'class_id',
        'entry_type',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'card_items' => 'array',
        'file_path' => 'array',
    ];

    public function resultRoot(): BelongsTo
    {
        return $this->belongsTo(ResultRoot::class);
    }

    public function class(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class, 'subject_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * card_items as an array. Older rows were saved as a JSON *string* inside the JSON column;
     * this reads both shapes so every report card keeps working.
     */
    public function items(): array
    {
        $items = $this->card_items;

        if (is_string($items)) {
            $items = json_decode($items, true);
        }

        return is_array($items) ? $items : [];
    }

    /** Stored path of the uploaded sheet (string or single-element array in legacy rows). */
    public function storedFile(): ?string
    {
        $path = $this->file_path;

        return is_array($path) ? ($path[0] ?? null) : ($path ?: null);
    }

    /** "XLSX", "CSV" or "MANUAL" for display. */
    public function methodLabel(): string
    {
        if ($this->entry_type === 'manual' || ! $this->storedFile()) {
            return 'MANUAL';
        }

        return strtoupper(pathinfo($this->storedFile(), PATHINFO_EXTENSION) ?: 'CSV');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class BoardMember extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'position',
        'category',
        'bio',
        'photo',
        'email',
        'phone',
        'linkedin_url',
        'is_featured',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'is_featured' => 'boolean',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $member) {
            if (blank($member->slug)) {
                $member->slug = static::makeUniqueSlug($member->name, $member->id);
            }
        });
    }

    public static function makeUniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'member';
        $slug = $base;
        $i = 2;

        while (static::query()
            ->when($ignoreId, fn (Builder $q) => $q->whereKeyNot($ignoreId))
            ->where('slug', $slug)
            ->exists()) {
            $slug = $base . '-' . $i;
            $i++;
        }

        return $slug;
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeFeatured(Builder $query): Builder
    {
        return $query->where('is_featured', true);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('name');
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function getPhotoUrlAttribute(): ?string
    {
        return site_image($this->photo);
    }

    public static function categoryOptions(): array
    {
        return [
            'board' => 'Board of Trustees',
            'executive' => 'Executive Council',
            'management' => 'Management',
            'member' => 'Member',
        ];
    }

    public function getCategoryLabelAttribute(): string
    {
        return static::categoryOptions()[$this->category] ?? Str::headline((string) $this->category);
    }
}

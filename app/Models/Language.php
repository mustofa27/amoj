<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Language extends Model
{
    use HasFactory;

    protected $fillable = [
        'slug',
        'name',
        'judge0_id',
        'monaco_language',
        'file_extension',
        'compiler_flags',
        'starter_template',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'judge0_id' => 'integer',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true)->orderBy('sort_order');
    }
}

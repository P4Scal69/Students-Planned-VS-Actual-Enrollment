<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class LoadHistory extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'name',
        'grade_file_name',
        'plan_file_name',
        'selected_programme',
        'notes',
        'compare_results',
        'grade_preview',
        'intake_overrides',
    ];

    protected $casts = [
        'compare_results' => 'array',
        'grade_preview' => 'array',
        'intake_overrides' => 'array',
        'notes' => 'string',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeForUser($query, $userId)
    {
        return $query->where('user_id', $userId);
    }
}
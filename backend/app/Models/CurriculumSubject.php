<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CurriculumSubject extends Model
{
    use HasFactory;

    protected $fillable = [
        'curriculum_id', 'subject_id', 'subject_category_id', 'semester_no',
        'credit_hours', 'is_compulsory', 'is_elective', 'is_one_time_requirement', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_compulsory' => 'boolean',
            'is_elective' => 'boolean',
            'is_one_time_requirement' => 'boolean',
        ];
    }

    public function curriculum(): BelongsTo
    {
        return $this->belongsTo(Curriculum::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function subjectCategory(): BelongsTo
    {
        return $this->belongsTo(SubjectCategory::class);
    }
}

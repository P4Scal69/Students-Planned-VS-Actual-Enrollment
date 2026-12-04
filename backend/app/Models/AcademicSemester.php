<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AcademicSemester extends Model
{
    use HasFactory;

    protected $fillable = [
        'academic_session', 'semester_no', 'label', 'allow_add_drop', 'start_date', 'end_date',
    ];

    protected function casts(): array
    {
        return [
            'allow_add_drop' => 'boolean',
            'start_date' => 'date',
            'end_date' => 'date',
        ];
    }

    public function studyPlanSubjects(): HasMany
    {
        return $this->hasMany(StudyPlanSubject::class);
    }

    public function studentSubjectHistories(): HasMany
    {
        return $this->hasMany(StudentSubjectHistory::class);
    }

    public function enrolments(): HasMany
    {
        return $this->hasMany(Enrolment::class);
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Subject extends Model
{
    use HasFactory;

    protected $fillable = ['code', 'name', 'description', 'default_credit_hours', 'status'];

    public function curriculumSubjects(): HasMany
    {
        return $this->hasMany(CurriculumSubject::class);
    }

    public function prerequisites(): HasMany
    {
        return $this->hasMany(SubjectPrerequisite::class, 'subject_id');
    }

    public function prerequisiteFor(): HasMany
    {
        return $this->hasMany(SubjectPrerequisite::class, 'prerequisite_subject_id');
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

    public function programmeSubjects()
    {
        return $this->hasManyThrough(
            Programme::class,
            CurriculumSubject::class,
            'subject_id',
            'id',
            'id',
            'programme_id'
        )->distinct();
    }
}

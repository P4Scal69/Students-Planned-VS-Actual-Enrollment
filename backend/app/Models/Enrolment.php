<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Enrolment extends Model
{
    use HasFactory;

    protected $fillable = [
        'student_id', 'subject_id', 'academic_semester_id', 'enrolment_import_id',
        'academic_session', 'semester_no', 'enrolment_status', 'source',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function academicSemester(): BelongsTo
    {
        return $this->belongsTo(AcademicSemester::class);
    }

    public function enrolmentImport(): BelongsTo
    {
        return $this->belongsTo(EnrolmentImport::class);
    }
}

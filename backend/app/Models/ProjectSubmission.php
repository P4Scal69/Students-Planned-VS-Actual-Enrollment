<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectSubmission extends Model
{
    use HasFactory;

    protected $fillable = [
        'student_id',
        'project_title',
        'supervisor_preference_1',
        'supervisor_preference_2',
        'supervisor_preference_3',
        'status',
        'admin_notes',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}

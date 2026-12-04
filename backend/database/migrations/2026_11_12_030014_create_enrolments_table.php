<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('enrolments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->restrictOnDelete();
            $table->foreignId('academic_semester_id')->nullable()->constrained('academic_semesters')->nullOnDelete();
            $table->foreignId('enrolment_import_id')->nullable()->constrained('enrolment_imports')->nullOnDelete();
            $table->string('academic_session');
            $table->unsignedTinyInteger('semester_no');
            $table->string('enrolment_status')->default('Enrolled');
            $table->string('source')->default('manual'); // manual, import
            $table->timestamps();

            $table->unique(['student_id', 'subject_id', 'academic_session', 'semester_no'], 'enrolment_unique');
            $table->index(['student_id', 'academic_session', 'semester_no']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('enrolments');
    }
};

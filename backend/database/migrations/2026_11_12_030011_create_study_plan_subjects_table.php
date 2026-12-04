<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('study_plan_subjects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('study_plan_id')->constrained('study_plans')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->restrictOnDelete();
            $table->foreignId('academic_semester_id')->nullable()->constrained('academic_semesters')->nullOnDelete();
            $table->unsignedTinyInteger('planned_semester_no');
            $table->foreignId('subject_category_id')->constrained('subject_categories')->restrictOnDelete();
            $table->unsignedTinyInteger('credit_hours');
            $table->string('status')->default('planned'); // planned, completed, repeated, exempted, outstanding
            $table->string('source')->default('generated'); // generated, manual
            $table->timestamps();

            $table->unique(['study_plan_id', 'subject_id', 'planned_semester_no'], 'study_plan_subject_unique');
            $table->index(['study_plan_id', 'planned_semester_no']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('study_plan_subjects');
    }
};

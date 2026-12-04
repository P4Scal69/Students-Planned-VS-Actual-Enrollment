<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('curriculum_subjects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('curriculum_id')->constrained('curriculums')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();
            $table->foreignId('subject_category_id')->constrained('subject_categories')->restrictOnDelete();
            $table->unsignedTinyInteger('semester_no');
            $table->unsignedTinyInteger('credit_hours');
            $table->boolean('is_compulsory')->default(true);
            $table->boolean('is_elective')->default(false);
            $table->boolean('is_one_time_requirement')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['curriculum_id', 'subject_id']);
            $table->index(['curriculum_id', 'semester_no']);
            $table->index(['subject_category_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('curriculum_subjects');
    }
};
